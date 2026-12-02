<?php

namespace App\Services\Documents;

use RuntimeException;
use Throwable;

class PhotoNormalizationService
{
    /**
     * Возвращает:
     *
     * [
     *     'main' => [
     *         'stream' => resource,
     *         'size' => int,
     *         'sha256' => string,
     *         'width' => int,
     *         'height' => int,
     *     ],
     *     'thumbnail' => [...],
     * ]
     *
     * Вызывающий код обязан закрыть оба потока.
     */
    public function normalize(
        string $sourcePath,
        string $mime
    ): array {
        if (!extension_loaded('imagick')) {
            throw new RuntimeException(
                'Для обработки фотографий требуется Imagick.'
            );
        }

        $maxSide = (int) config(
            'documents.photos.optimized_max_side',
            1536
        );

        $thumbnailSide = (int) config(
            'documents.photos.preview_max_side',
            380
        );

        $quality = (int) config(
            'documents.photos.jpeg_quality',
            82
        );

        $thumbnailQuality = (int) config(
            'documents.photos.preview_jpeg_quality',
            70
        );

        $maxPixels = (int) config(
            'documents.photos.max_pixels',
            80000000
        );

        $maxOutputBytes = (int) config(
            'documents.photos.max_output_bytes',
            400 * 1024
        );

        $previewMaxOutputBytes = (int) config(
            'documents.photos.preview_max_output_bytes',
            80 * 1024
        );

        $minQuality = (int) config(
            'documents.photos.min_jpeg_quality',
            35
        );

        if ($maxOutputBytes <= 0) {
            throw new RuntimeException(
                'Некорректный лимит размера фотографии.'
            );
        }

        $sourceSize = filesize($sourcePath);

        if ($sourceSize === false || $sourceSize <= 0) {
            throw new RuntimeException(
                'Не удалось определить размер фотографии.'
            );
        }

        if (
            $maxSide <= 0
            || $thumbnailSide <= 0
            || $thumbnailSide > $maxSide
            || $quality < 1
            || $quality > 100
            || $thumbnailQuality < 1
            || $thumbnailQuality > 100
            || $maxPixels <= 0
        ) {
            throw new RuntimeException(
                'Некорректные настройки обработки фотографий.'
            );
        }

        /*
         * Сначала читаем заголовки.
         * Полное декодирование исходника выполняется ниже.
         */
        $probe = new \Imagick();

        try {
            $probe->pingImage($sourcePath . '[0]');

            $width = $probe->getImageWidth();
            $height = $probe->getImageHeight();

            if (
                $width <= 0
                || $height <= 0
                || $width > intdiv($maxPixels, $height)
            ) {
                throw new RuntimeException(
                    'Изображение превышает допустимые размеры.'
                );
            }
            $canPreserveMain = $mime === 'image/jpeg'
                && $sourceSize <= $maxOutputBytes
                && max($width, $height) <= $maxSide;
        } finally {
            $probe->clear();
            $probe->destroy();
        }

        $image = new \Imagick();
        $thumbnailImage = null;

        $main = null;
        $thumbnail = null;

        try {
            if ($mime === 'image/jpeg') {
                $image->setOption(
                    'jpeg:size',
                    "{$maxSide}x{$maxSide}"
                );
            }

            /*
             * Декодируем только первый кадр.
             * Миниатюру получаем из этого же изображения,
             * не открывая исходник повторно.
             */
            $image->readImage($sourcePath . '[0]');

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

            if (
                $image->getImageWidth() > $maxSide
                || $image->getImageHeight() > $maxSide
            ) {
                $image->thumbnailImage(
                    $maxSide,
                    $maxSide,
                    true
                );
            }

            /*
             * JPEG не поддерживает прозрачность.
             * Прозрачные области делаем белыми.
             */
            $image->setImageBackgroundColor(
                new \ImagickPixel('white')
            );

            $flattened = $image->mergeImageLayers(
                \Imagick::LAYERMETHOD_FLATTEN
            );

            $image->clear();
            $image->destroy();

            $image = $flattened;

            $image->stripImage();
            $image->setImagePage(0, 0, 0, 0);

            /*
             * Клонируем изображение в памяти ДО JPEG-кодирования.
             * Миниатюра не создаётся из повторно прочитанного JPEG.
             */
            $thumbnailImage = clone $image;

            if (
                $thumbnailImage->getImageWidth() > $thumbnailSide
                || $thumbnailImage->getImageHeight() > $thumbnailSide
            ) {
                $thumbnailImage->thumbnailImage(
                    $thumbnailSide,
                    $thumbnailSide,
                    true
                );
            }

            if ($canPreserveMain) {
                /*
                 * JPEG уже подходит:
                 * размер не больше 400 КБ,
                 * разрешение не превышает maxSide.
                 *
                 * Основной файл сохраняем байт-в-байт
                 * без повторного JPEG-кодирования.
                 */
                $main = $this->copyOriginalJpeg(
                    $sourcePath,
                    (int) $sourceSize,
                    $width,
                    $height
                );
            } else {
                /*
                 * Большой JPEG, PNG, HEIC, WebP и другие
                 * форматы преобразуются в JPEG до лимита.
                 */
                $main = $this->encodeJpeg(
                    $image,
                    $quality,
                    $maxOutputBytes,
                    $minQuality
                );
            }

            $thumbnail = $this->encodeJpeg(
                $thumbnailImage,
                $thumbnailQuality,
                $previewMaxOutputBytes,
                $minQuality
            );

            return [
                'main' => $main,
                'thumbnail' => $thumbnail,
            ];
        } catch (Throwable $error) {
            foreach ([$main, $thumbnail] as $result) {
                if (
                    is_array($result)
                    && is_resource($result['stream'] ?? null)
                ) {
                    fclose($result['stream']);
                }
            }

            throw $error;
        } finally {
            $image->clear();
            $image->destroy();

            if ($thumbnailImage instanceof \Imagick) {
                $thumbnailImage->clear();
                $thumbnailImage->destroy();
            }
        }
    }

    private function encodeJpeg(
        \Imagick $source,
        int $preferredQuality,
        int $maxBytes,
        int $minQuality
    ): array {
        if ($maxBytes <= 0) {
            throw new RuntimeException(
                'Некорректный лимит размера JPEG.'
            );
        }

        $minQuality = max(10, min(90, $minQuality));

        $preferredQuality = max(
            $minQuality,
            min(95, $preferredQuality)
        );

        $working = clone $source;

        try {
            /*
             * Сначала пытаемся уложиться в лимит
             * только изменением качества.
             */
            for ($resizeAttempt = 0; $resizeAttempt < 12; $resizeAttempt++) {
                $low = $minQuality;
                $high = $preferredQuality;
                $best = null;

                /*
                 * Ищем самое высокое качество,
                 * которое помещается в maxBytes.
                 */
                while ($low <= $high) {
                    $quality = intdiv($low + $high, 2);

                    $candidate = $this->encodeJpegCandidate(
                        $working,
                        $quality
                    );

                    if ($candidate['size'] <= $maxBytes) {
                        if (
                            is_array($best)
                            && is_resource($best['stream'] ?? null)
                        ) {
                            fclose($best['stream']);
                        }

                        $best = $candidate;
                        $low = $quality + 1;
                    } else {
                        fclose($candidate['stream']);
                        $high = $quality - 1;
                    }
                }

                if (is_array($best)) {
                    $metadata = stream_get_meta_data(
                        $best['stream']
                    );

                    $sha256 = hash_file(
                        'sha256',
                        $metadata['uri']
                    );

                    if (
                        $sha256 === false
                        || !rewind($best['stream'])
                    ) {
                        fclose($best['stream']);

                        throw new RuntimeException(
                            'Не удалось проверить подготовленный JPEG.'
                        );
                    }

                    return [
                        'stream' => $best['stream'],
                        'size' => $best['size'],
                        'sha256' => $sha256,
                        'width' => $best['width'],
                        'height' => $best['height'],
                        'quality' => $best['quality'],
                    ];
                }

                /*
                 * Даже при минимальном качестве файл слишком большой.
                 * Уменьшаем изображение ещё на 15 процентов.
                 */
                $currentWidth = $working->getImageWidth();
                $currentHeight = $working->getImageHeight();
                $currentSide = max($currentWidth, $currentHeight);

                $nextSide = max(
                    320,
                    (int) floor($currentSide * 0.85)
                );

                if ($nextSide >= $currentSide) {
                    break;
                }

                $working->thumbnailImage(
                    $nextSide,
                    $nextSide,
                    true
                );
            }
        } finally {
            $working->clear();
            $working->destroy();
        }

        throw new RuntimeException(
            'Не удалось сжать изображение до '
            . number_format($maxBytes / 1024, 0, ',', ' ')
            . ' КБ.'
        );
    }
    private function copyOriginalJpeg(
        string $sourcePath,
        int $size,
        int $width,
        int $height
    ): array {
        $stream = tmpfile();

        if ($stream === false) {
            throw new RuntimeException(
                'Не удалось создать поток исходного JPEG.'
            );
        }

        $source = fopen($sourcePath, 'rb');

        if ($source === false) {
            fclose($stream);

            throw new RuntimeException(
                'Не удалось открыть исходный JPEG.'
            );
        }

        try {
            $copied = stream_copy_to_stream(
                $source,
                $stream
            );
        } finally {
            fclose($source);
        }

        if (
            $copied === false
            || $copied !== $size
            || !fflush($stream)
            || !rewind($stream)
        ) {
            fclose($stream);

            throw new RuntimeException(
                'Не удалось скопировать исходный JPEG.'
            );
        }

        $metadata = stream_get_meta_data($stream);
        $sha256 = hash_file('sha256', $metadata['uri']);

        if ($sha256 === false) {
            fclose($stream);

            throw new RuntimeException(
                'Не удалось вычислить SHA-256 исходного JPEG.'
            );
        }

        return [
            'stream' => $stream,
            'size' => $size,
            'sha256' => $sha256,
            'width' => $width,
            'height' => $height,
            'quality' => null,
            'preserved' => true,
        ];
    }
    private function encodeJpegCandidate(
        \Imagick $source,
        int $quality
    ): array {
        $stream = tmpfile();

        if ($stream === false) {
            throw new RuntimeException(
                'Не удалось создать временный JPEG.'
            );
        }

        $image = clone $source;

        try {
            $image->setImageFormat('jpeg');
            $image->setImageCompression(
                \Imagick::COMPRESSION_JPEG
            );
            $image->setImageCompressionQuality($quality);
            $image->setInterlaceScheme(
                \Imagick::INTERLACE_PLANE
            );
            $image->setImagePage(0, 0, 0, 0);

            if (!$image->writeImageFile($stream)) {
                throw new RuntimeException(
                    'Не удалось записать JPEG-кандидат.'
                );
            }

            if (!fflush($stream)) {
                throw new RuntimeException(
                    'Не удалось сбросить буфер JPEG.'
                );
            }

            $stat = fstat($stream);
            $size = (int) ($stat['size'] ?? 0);

            if ($size <= 0) {
                throw new RuntimeException(
                    'Получен пустой JPEG.'
                );
            }

            return [
                'stream' => $stream,
                'size' => $size,
                'width' => $image->getImageWidth(),
                'height' => $image->getImageHeight(),
                'quality' => $quality,
            ];
        } catch (Throwable $error) {
            fclose($stream);

            throw $error;
        } finally {
            $image->clear();
            $image->destroy();
        }
    }
}

