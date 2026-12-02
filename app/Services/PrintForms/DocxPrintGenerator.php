<?php

namespace App\Services\PrintForms;

use App\Models\LegalEntity;
use PhpOffice\PhpWord\TemplateProcessor;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DocxPrintGenerator
{
    /**
     * Заполняет шаблон docx данными и опционально внедряет факсимиле.
     */
    public function generate(
        string $templateFilePath,
        array $placeholders,
        bool $useFacsimile = false,
        ?LegalEntity $legalEntity = null,
        array $partsRows = [],
        array $worksRows = []
    ): string {
        if (!file_exists($templateFilePath)) {
            throw new RuntimeException("Файл шаблона не найден: {$templateFilePath}");
        }

        $template = new TemplateProcessor($templateFilePath);

        // 1. Простая подстановка скалярных переменных
        foreach ($placeholders as $key => $val) {
            $template->setValue($key, (string) $val);
        }

        // 2. Обработка табличной части: Запчасти
        if (!empty($partsRows)) {
            $template->cloneRow('part_name', count($partsRows));
            $i = 1;
            foreach ($partsRows as $row) {
                $template->setValue("n#{$i}", $row['n']);
                $template->setValue("part_name#{$i}", $row['part_name']);
                $template->setValue("part_code#{$i}", $row['part_code']);
                $template->setValue("part_qty#{$i}", $row['part_qty']);
                $template->setValue("part_price#{$i}", $row['part_price']);
                $template->setValue("part_sum#{$i}", $row['part_sum']);
                $i++;
            }
        }

        // 3. Обработка табличной части: Работы
        if (!empty($worksRows)) {
            $template->cloneRow('work_name', count($worksRows));
            $i = 1;
            foreach ($worksRows as $row) {
                $template->setValue("n#{$i}", $row['n']);
                $template->setValue("work_name#{$i}", $row['work_name']);
                $template->setValue("work_code#{$i}", $row['work_code']);
                $template->setValue("work_hours#{$i}", $row['work_hours']);
                $template->setValue("work_rate#{$i}", $row['work_rate']);
                $template->setValue("work_sum#{$i}", $row['work_sum']);
                $i++;
            }
        }

        // 4. Вставка электронного факсимиле (Штамп + Подпись)
        $this->processFacsimile($template, $useFacsimile, $legalEntity);

        // 5. Сохранение во временный файл
        $tmpFileName = 'doc_' . uniqid() . '.docx';
        $tmpDir = storage_path('app/temp');
        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }
        $tmpPath = $tmpDir . DIRECTORY_SEPARATOR . $tmpFileName;
        $template->saveAs($tmpPath);

        return $tmpPath;
    }

    /**
     * Если $useFacsimile === true и у юрлица есть картинка — ставим изображение.
     * Если $useFacsimile === false или картинки нет — очищаем тег (убираем `${facsimile}`).
     */
    protected function processFacsimile(TemplateProcessor $template, bool $useFacsimile, ?LegalEntity $legalEntity): void
    {
        $facsimileSet = false;

        if ($useFacsimile && $legalEntity) {
            $imagePath = null;

            // Приоритет 1: цельный штамп-факсимиле (печать + подпись в одном PNG)
            if ($legalEntity->facsimile_path && Storage::disk('public')->exists($legalEntity->facsimile_path)) {
                $imagePath = Storage::disk('public')->path($legalEntity->facsimile_path);
            }
            // Приоритет 2: только печать, если цельного нет
            elseif ($legalEntity->stamp_path && Storage::disk('public')->exists($legalEntity->stamp_path)) {
                $imagePath = Storage::disk('public')->path($legalEntity->stamp_path);
            }

            if ($imagePath) {
                // Ставим картинку в плейсхолдер ${facsimile}
                $template->setImageValue('facsimile', [
                    'path' => $imagePath,
                    'width' => 160,
                    'height' => 160,
                    'ratio' => true
                ]);
                $facsimileSet = true;
            }
        }

        if (!$facsimileSet) {
            // Если без факсимиле — просто удаляем тег из документа, чтобы в бланке не оставалось `${facsimile}`
            $template->setValue('facsimile', '');
        }
    }
}