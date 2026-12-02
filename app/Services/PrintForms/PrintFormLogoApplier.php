<?php

namespace App\Services\PrintForms;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;

class PrintFormLogoApplier
{
    public function available(int $legalEntityId): bool
    {
        try {
            $this->resolvePath($legalEntityId);

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    public function apply(
        TemplateProcessor $processor,
        ?int $legalEntityId,
        bool $withLogo
    ): void {
        $hasMarker = in_array(
            'company_logo',
            $processor->getVariables(),
            true
        );

        /*
         * Не каждый бланк обязан содержать логотип.
         */
        if (!$hasMarker) {
            return;
        }

        if (!$withLogo) {
            $processor->setValue('company_logo', '');
            return;
        }

        if (!$legalEntityId) {
            throw new RuntimeException(
                'Не определено юридическое лицо для логотипа.'
            );
        }

        $path = $this->resolvePath($legalEntityId);

        /*
         * Обычное изображение в тексте.
         * Размер ограничен рамкой, пропорции сохраняются.
         */
        $processor->setImageValue('company_logo', [
            'path' => $path,
            'width' => 330,
            'height' => 145,
            'ratio' => true,
        ]);
    }

    private function resolvePath(int $legalEntityId): string
    {
        $relativePath = DB::table('legal_entities')
            ->where('id', $legalEntityId)
            ->value('logo_image_path');

        if (
            !is_string($relativePath)
            || trim($relativePath) === ''
        ) {
            throw new RuntimeException(
                'У юридического лица не загружен логотип.'
            );
        }

        /*
         * legal_assets должен быть закрытым локальным диском.
         * Не разрешаем выйти за его корневой каталог.
         */
        $disk = Storage::disk('legal_assets');

        $root = realpath($disk->path(''));
        $path = realpath($disk->path($relativePath));

        if ($root === false || $path === false || !is_file($path)) {
            throw new RuntimeException(
                'Файл логотипа отсутствует.'
            );
        }

        $normalizedRoot = str_replace('\\', '/', $root);
        $normalizedPath = str_replace('\\', '/', $path);

        if (PHP_OS_FAMILY === 'Windows') {
            $normalizedRoot = strtolower($normalizedRoot);
            $normalizedPath = strtolower($normalizedPath);
        }

        if (
            !str_starts_with(
                $normalizedPath,
                rtrim($normalizedRoot, '/') . '/'
            )
        ) {
            throw new RuntimeException(
                'Недопустимый путь логотипа.'
            );
        }

        $size = filesize($path);

        if (
            $size === false
            || $size <= 0
            || $size > 10 * 1024 * 1024
        ) {
            throw new RuntimeException(
                'Размер логотипа недопустим.'
            );
        }

        $image = @getimagesize($path);

        if (
            $image === false
            || !in_array(
                $image['mime'] ?? '',
                ['image/png', 'image/jpeg'],
                true
            )
        ) {
            throw new RuntimeException(
                'Для печатной формы нужен логотип PNG или JPEG.'
            );
        }

        if (
            $image[0] > 12000
            || $image[1] > 12000
        ) {
            throw new RuntimeException(
                'Разрешение логотипа слишком большое.'
            );
        }

        return $path;
    }
}