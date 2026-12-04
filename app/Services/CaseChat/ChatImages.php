<?php

namespace App\Services\CaseChat;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class ChatImages
{
    public const DISK = 'case_chat_images';

    private const MAX_FILES = 8;

    private const MAX_BYTES = 400 * 1024;

    private const THUMB_MAX_BYTES = 80 * 1024;

    private const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

    private const MAX_PIXELS = 20_000_000;

    private const MAX_SIDE = 12_000;

    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Подготавливает изображения до транзакции сообщения.
     *
     * Возвращаемые данные передаются в attach().
     */
    public function prepare(
        array $uploads,
        int $applicationId
    ): array {
        if ($uploads === []) {
            return [];
        }

        if ($applicationId <= 0) {
            throw new RuntimeException(
                'Не определено дело для изображений чата.'
            );
        }

        if (count($uploads) > self::MAX_FILES) {
            $this->invalid(
                'Можно приложить не более восьми изображений.'
            );
        }

        if (
            !$this->hasImagick()
            && (
                !extension_loaded('gd')
                || !function_exists('imagejpeg')
            )
        ) {
            throw new RuntimeException(
                'В PHP, обслуживающем веб-приложение, '
                . 'не доступен ни Imagick, ни GD с поддержкой JPEG.'
            );
        }

        $prepared = [];

        try {
            foreach (array_values($uploads) as $index => $upload) {
                $prepared[] = $this->prepareOne(
                    $upload,
                    $applicationId,
                    $index
                );
            }

            return $prepared;
        } catch (Throwable $error) {
            $this->discardUnattached($prepared);

            throw $error;
        }
    }

    /**
     * Вызывается внутри транзакции создания сообщения.
     */
    public function attach(
        int $messageId,
        array $prepared
    ): void {
        foreach ($prepared as $file) {
            DB::table('case_chat_attachments')->insert([
                'message_id' => $messageId,
                'disk' => self::DISK,
                'path' => $file['path'],
                'original_name' => $file['original_name'],
                'mime' => $file['mime'],
                'size' => $file['size'],
                'document_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * После commit связанные файлы остаются.
     * После rollback неподключённые файлы удаляются.
     */
    public function discardUnattached(array $prepared): void
    {
        foreach ($prepared as $file) {
            try {
                $attached = DB::table('case_chat_attachments')
                    ->where('disk', self::DISK)
                    ->where('path', $file['path'])
                    ->exists();

                if ($attached) {
                    continue;
                }

                $deleted = Storage::disk(self::DISK)
                    ->deleteDirectory($file['directory']);

                if (!$deleted) {
                    report(new RuntimeException(
                        'Не удалось удалить неподключённые '
                        . 'изображения чата: '
                        . $file['directory']
                    ));
                }
            } catch (Throwable $error) {
                /*
                 * При недоступности БД не удаляем файл:
                 * он может принадлежать сохранённому сообщению.
                 */
                report($error);
            }
        }
    }

    private function prepareOne(
        mixed $upload,
        int $applicationId,
        int $index
    ): array {
        if (
            !$upload instanceof UploadedFile
            || !$upload->isValid()
        ) {
            $this->invalid(
                'Изображение не было загружено полностью.',
                $index
            );
        }

        $sourcePath = $upload->getRealPath();

        if (!$sourcePath || !is_file($sourcePath)) {
            $this->invalid(
                'Не найден загруженный файл.',
                $index
            );
        }

        $sourceSize = filesize($sourcePath);

        if (
            $sourceSize === false
            || $sourceSize <= 0
            || $sourceSize > self::MAX_UPLOAD_BYTES
        ) {
            $this->invalid(
                'Размер изображения должен быть больше нуля '
                . 'и не превышать 10 МиБ.',
                $index
            );
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))
            ->file($sourcePath);

        if (
            !is_string($mime)
            || !isset(self::MIME_EXTENSIONS[$mime])
        ) {
            $this->invalid(
                'Разрешены только JPEG, PNG и WebP.',
                $index
            );
        }

        $dimensions = @getimagesize($sourcePath);

        if (
            !is_array($dimensions)
            || ($dimensions['mime'] ?? null) !== $mime
        ) {
            $this->invalid(
                'Файл не является поддерживаемым изображением.',
                $index
            );
        }

        $this->validateDimensions(
            (int) $dimensions[0],
            (int) $dimensions[1],
            $index
        );

        /*
         * GD может прочитать только первый кадр анимации.
         * Поэтому APNG и анимированный WebP отклоняем
         * до выбора библиотеки декодирования.
         */
        $this->assertStaticImage(
            $sourcePath,
            $mime,
            (int) $sourceSize,
            $index
        );

        $directory = $applicationId . '/' . Str::uuid();

        $disk = Storage::disk(self::DISK);

        $image = null;

        try {
            /*
             * Полностью декодируем изображение.
             * Одной проверки getimagesize() недостаточно.
             */
            $image = $this->decode(
                $sourcePath,
                $mime,
                $index
            );

            [$width, $height] = $this->dimensions($image);

            $this->validateDimensions(
                $width,
                $height,
                $index
            );

            $extension = self::MIME_EXTENSIONS[$mime];

            if ($sourceSize <= self::MAX_BYTES) {
                /*
                 * Подходящий исходник сохраняем байт-в-байт.
                 */
                $publishedBytes = file_get_contents($sourcePath);

                if (
                    !is_string($publishedBytes)
                    || strlen($publishedBytes) !== $sourceSize
                ) {
                    throw new RuntimeException(
                        'Не удалось прочитать исходное изображение.'
                    );
                }
            } else {
                /*
                 * Большие изображения преобразуем в JPEG.
                 * Сначала уменьшаем качество, затем разрешение.
                 */
                $publishedBytes = $this->encodeWithinLimit(
                    $image,
                    self::MAX_BYTES,
                    2400,
                    1.0
                );

                $mime = 'image/jpeg';
                $extension = 'jpg';
            }

            /*
             * Не увеличиваем миниатюру.
             * Максимум 320 px и не больше половины
             * линейных размеров декодированного изображения.
             */
            $thumbnailBytes = $this->encodeWithinLimit(
                $image,
                self::THUMB_MAX_BYTES,
                320,
                0.5
            );

            $path = $directory . '/image.' . $extension;

            $this->storeBytes(
                $path,
                $publishedBytes
            );

            $this->storeBytes(
                $directory . '/thumb.jpg',
                $thumbnailBytes
            );

            $baseName = pathinfo(
                str_replace(
                    '\\',
                    '/',
                    $upload->getClientOriginalName()
                ),
                PATHINFO_FILENAME
            );

            $baseName = preg_replace(
                '/[\x00-\x1F\x7F]/u',
                '',
                $baseName
            );

            $baseName = mb_substr(
                trim((string) $baseName),
                0,
                150
            );

            return [
                'directory' => $directory,
                'path' => $path,
                'original_name' =>
                    ($baseName !== '' ? $baseName : 'Фото')
                    . '.'
                    . $extension,
                'mime' => $mime,
                'size' => strlen($publishedBytes),
            ];
        } catch (Throwable $error) {
            try {
                if (!$disk->deleteDirectory($directory)) {
                    report(new RuntimeException(
                        'Не удалось очистить каталог '
                        . 'изображения чата: '
                        . $directory
                    ));
                }
            } catch (Throwable $cleanupError) {
                report($cleanupError);
            }

            throw $error;
        } finally {
            $this->release($image);
        }
    }

    private function hasImagick(): bool
    {
        return extension_loaded('imagick')
            && class_exists(\Imagick::class);
    }

    /**
     * Возвращает Imagick либо GdImage.
     */
    private function decode(
        string $path,
        string $mime,
        int $index
    ): object {
        if ($this->hasImagick()) {
            $image = new \Imagick();

            try {
                if (!$image->readImage($path)) {
                    $this->invalid(
                        'Не удалось декодировать изображение.',
                        $index
                    );
                }

                if ($image->getNumberImages() !== 1) {
                    $this->invalid(
                        'Анимированные изображения '
                        . 'пока не поддерживаются.',
                        $index
                    );
                }

                $image->autoOrient();

                $image->setImageOrientation(
                    \Imagick::ORIENTATION_TOPLEFT
                );

                if (
                    $image->getImageColorspace()
                    !== \Imagick::COLORSPACE_SRGB
                ) {
                    $image->transformImageColorspace(
                        \Imagick::COLORSPACE_SRGB
                    );
                }

                $image->setImagePage(0, 0, 0, 0);

                return $image;
            } catch (Throwable $error) {
                $this->release($image);

                throw $error;
            }
        }

        $decoder = match ($mime) {
            'image/jpeg' => 'imagecreatefromjpeg',
            'image/png' => 'imagecreatefrompng',
            'image/webp' => 'imagecreatefromwebp',
            default => null,
        };

        if (!$decoder || !function_exists($decoder)) {
            $this->invalid(
                'Текущая сборка PHP GD не поддерживает '
                . 'этот формат изображения.',
                $index
            );
        }

        $image = @$decoder($path);

        if (!$image instanceof \GdImage) {
            $this->invalid(
                'Не удалось декодировать изображение. '
                . 'Файл повреждён или имеет неподдерживаемые особенности.',
                $index
            );
        }

        try {
            /*
             * EXIF доступен не во всех сборках PHP.
             * При наличии учитываем ориентацию JPEG.
             */
            if (
                $mime === 'image/jpeg'
                && function_exists('exif_read_data')
            ) {
                $exif = @exif_read_data($path);

                $orientation = is_array($exif)
                    ? (int) ($exif['Orientation'] ?? 1)
                    : 1;

                if (in_array($orientation, [2, 5, 7], true)) {
                    imageflip($image, IMG_FLIP_HORIZONTAL);
                } elseif ($orientation === 4) {
                    imageflip($image, IMG_FLIP_VERTICAL);
                }

                $angle = match ($orientation) {
                    3 => 180,
                    5, 8 => 90,
                    6, 7 => -90,
                    default => 0,
                };

                if ($angle !== 0) {
                    $rotated = imagerotate(
                        $image,
                        $angle,
                        0xFFFFFF
                    );

                    if (!$rotated instanceof \GdImage) {
                        throw new RuntimeException(
                            'Не удалось повернуть изображение.'
                        );
                    }

                    $this->release($image);
                    $image = $rotated;
                }
            }

            return $image;
        } catch (Throwable $error) {
            $this->release($image);

            throw $error;
        }
    }

    private function dimensions(object $image): array
    {
        if ($image instanceof \Imagick) {
            return [
                $image->getImageWidth(),
                $image->getImageHeight(),
            ];
        }

        return [
            imagesx($image),
            imagesy($image),
        ];
    }

    private function validateDimensions(
        int $width,
        int $height,
        int $index
    ): void {
        if (
            $width <= 0
            || $height <= 0
            || $width > self::MAX_SIDE
            || $height > self::MAX_SIDE
            || $width > intdiv(self::MAX_PIXELS, $height)
        ) {
            $this->invalid(
                'Слишком большое разрешение изображения. '
                . 'Допускается до 20 мегапикселей '
                . 'и до 12 000 пикселей по стороне.',
                $index
            );
        }
    }

    /**
     * Создаёт отдельную уменьшенную копию на белом фоне.
     * Исходное изображение не изменяет.
     */
    private function fitted(
        object $source,
        int $maxSide,
        float $maxScale
    ): object {
        [$width, $height] = $this->dimensions($source);

        $scale = min(
            1.0,
            $maxScale,
            $maxSide / max($width, $height)
        );

        $newWidth = max(
            1,
            (int) floor($width * $scale)
        );

        $newHeight = max(
            1,
            (int) floor($height * $scale)
        );

        if ($source instanceof \Imagick) {
            $copy = clone $source;
            $flattened = null;

            try {
                if (
                    $newWidth !== $width
                    || $newHeight !== $height
                ) {
                    $copy->thumbnailImage(
                        $newWidth,
                        $newHeight,
                        true
                    );
                }

                $copy->setImagePage(0, 0, 0, 0);

                $copy->setImageBackgroundColor(
                    new \ImagickPixel('white')
                );

                $flattened = $copy->mergeImageLayers(
                    \Imagick::LAYERMETHOD_FLATTEN
                );

                $flattened->stripImage();
                $flattened->setImagePage(0, 0, 0, 0);

                return $flattened;
            } catch (Throwable $error) {
                $this->release($flattened);

                throw $error;
            } finally {
                $this->release($copy);
            }
        }

        $copy = imagecreatetruecolor(
            $newWidth,
            $newHeight
        );

        if (!$copy instanceof \GdImage) {
            throw new RuntimeException(
                'Не удалось создать рабочее изображение.'
            );
        }

        try {
            $white = imagecolorallocate(
                $copy,
                255,
                255,
                255
            );

            imagefilledrectangle(
                $copy,
                0,
                0,
                $newWidth - 1,
                $newHeight - 1,
                $white
            );

            imagealphablending($copy, true);

            $copied = imagecopyresampled(
                $copy,
                $source,
                0,
                0,
                0,
                0,
                $newWidth,
                $newHeight,
                $width,
                $height
            );

            if (!$copied) {
                throw new RuntimeException(
                    'Не удалось уменьшить изображение.'
                );
            }

            return $copy;
        } catch (Throwable $error) {
            $this->release($copy);

            throw $error;
        }
    }

    private function encodeWithinLimit(
        object $source,
        int $maxBytes,
        int $maxSide,
        float $maxScale
    ): string {
        $work = $this->fitted(
            $source,
            $maxSide,
            $maxScale
        );

        try {
            for ($step = 0; $step < 16; $step++) {
                foreach ([82, 74, 66, 58, 50, 42] as $quality) {
                    $bytes = $this->jpegBytes(
                        $work,
                        $quality
                    );

                    if (strlen($bytes) <= $maxBytes) {
                        return $bytes;
                    }
                }

                [$width, $height] = $this->dimensions($work);

                if ($width === 1 && $height === 1) {
                    break;
                }

                $smaller = $this->fitted(
                    $work,
                    max($width, $height),
                    0.8
                );

                $this->release($work);
                $work = $smaller;
            }

            throw new RuntimeException(
                'Не удалось сжать изображение до '
                . (int) ($maxBytes / 1024)
                . ' КиБ.'
            );
        } finally {
            $this->release($work);
        }
    }

    private function jpegBytes(
        object $source,
        int $quality
    ): string {
        if ($source instanceof \Imagick) {
            $copy = clone $source;

            try {
                $copy->setImageFormat('jpeg');

                $copy->setImageCompression(
                    \Imagick::COMPRESSION_JPEG
                );

                $copy->setImageCompressionQuality($quality);
                $copy->stripImage();

                $bytes = $copy->getImageBlob();

                if ($bytes === '') {
                    throw new RuntimeException(
                        'Получен пустой JPEG.'
                    );
                }

                return $bytes;
            } finally {
                $this->release($copy);
            }
        }

        ob_start();

        try {
            $encoded = imagejpeg(
                $source,
                null,
                $quality
            );

            $bytes = ob_get_contents();

            if (
                !$encoded
                || !is_string($bytes)
                || $bytes === ''
            ) {
                throw new RuntimeException(
                    'Не удалось закодировать JPEG.'
                );
            }

            return $bytes;
        } finally {
            ob_end_clean();
        }
    }

    private function storeBytes(
        string $path,
        string $bytes
    ): void {
        if ($bytes === '') {
            throw new RuntimeException(
                'Нельзя сохранить пустое изображение.'
            );
        }

        $disk = Storage::disk(self::DISK);

        $stored = $disk->put(
            $path,
            $bytes,
            ['visibility' => 'private']
        );

        if (
            !$stored
            || (int) $disk->size($path) !== strlen($bytes)
        ) {
            throw new RuntimeException(
                'Хранилище не подтвердило сохранение изображения.'
            );
        }
    }

    /**
     * Проверяем структуру контейнера PNG/WebP,
     * не разыскивая сигнатуры внутри сжатых пикселей.
     */
    private function assertStaticImage(
        string $path,
        string $mime,
        int $size,
        int $index
    ): void {
        if ($mime === 'image/jpeg') {
            return;
        }

        $stream = fopen($path, 'rb');

        if ($stream === false) {
            throw new RuntimeException(
                'Не удалось открыть изображение для проверки.'
            );
        }

        try {
            $offset = $mime === 'image/png' ? 8 : 12;

            if (fseek($stream, $offset) !== 0) {
                $this->invalid(
                    'Не удалось прочитать структуру изображения.',
                    $index
                );
            }

            while ($offset < $size) {
                $header = fread($stream, 8);

                if ($header === false || strlen($header) !== 8) {
                    $this->invalid(
                        'Повреждена структура изображения.',
                        $index
                    );
                }

                if ($mime === 'image/png') {
                    $length = unpack(
                        'Nlength',
                        substr($header, 0, 4)
                    )['length'];

                    $type = substr($header, 4, 4);

                    $skip = $length + 4;
                    $animated = $type === 'acTL';
                } else {
                    $type = substr($header, 0, 4);

                    $length = unpack(
                        'Vlength',
                        substr($header, 4, 4)
                    )['length'];

                    $skip = $length + ($length % 2);

                    $animated = in_array(
                        $type,
                        ['ANIM', 'ANMF'],
                        true
                    );
                }

                if ($animated) {
                    $this->invalid(
                        'Анимированные изображения '
                        . 'пока не поддерживаются.',
                        $index
                    );
                }

                if ($skip > $size - $offset - 8) {
                    $this->invalid(
                        'Повреждена структура изображения.',
                        $index
                    );
                }

                if (fseek($stream, $skip, SEEK_CUR) !== 0) {
                    $this->invalid(
                        'Не удалось проверить изображение.',
                        $index
                    );
                }

                $offset += 8 + $skip;

                if (
                    $mime === 'image/png'
                    && $type === 'IEND'
                ) {
                    return;
                }
            }

            if ($mime === 'image/png') {
                $this->invalid(
                    'Не найден завершающий блок PNG.',
                    $index
                );
            }
        } finally {
            fclose($stream);
        }
    }

    private function release(?object $image): void
    {
        if ($image instanceof \Imagick) {
            $image->clear();
            $image->destroy();
        } elseif ($image instanceof \GdImage) {
            imagedestroy($image);
        }
    }

    private function invalid(
        string $message,
        ?int $index = null
    ): never {
        throw ValidationException::withMessages([
            $index === null
            ? 'images'
            : 'images.' . $index => $message,
        ]);
    }
}