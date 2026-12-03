<?php

namespace App\Services\PrintForms;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;
use Throwable;

class DocxFormPreviewGenerator
{
    public function __construct(
        private PrintFormFacsimileApplier $facsimileApplier,
        private PrintFormLogoApplier $logoApplier
    ) {
    }

    public function generate(
        array $context,
        string $formCode,
        ?int $legalEntityId = null,
        bool $withFacsimile = false,
        bool $withLogo = false
    ): string {
        $supportedForms = [
            // Работающий комплект счёта.
            'sch',
            'zn',
            'sch_def',

            // Обычные формы документов клиента.
            'dk',
            'if',
            'sogl',

            // Обычные формы движения автомобиля.
            'ap',
            'ap_osmotr',
            'as',

            'pzn',
            'avr',
            'upd',
            'upd_def',
            'ds',
            'hda',
            'pzn',
            'rv',
        ];

        if (!in_array($formCode, $supportedForms, true)) {
            throw new RuntimeException(
                "Генератор формы {$formCode} пока не подключён."
            );
        }

        $template = $context['template'] ?? null;
        $placeholders = $context['placeholders'] ?? null;

        if (
            !is_array($template)
            || !is_array($placeholders)
        ) {
            throw new RuntimeException(
                "Не подготовлен контекст формы {$formCode}."
            );
        }

        if (($template['disk'] ?? null) !== 'print_templates') {
            throw new RuntimeException(
                'Недопустимый диск шаблона.'
            );
        }

        $formId = (int) ($template['form_id'] ?? 0);
        $relativePath = $template['path'] ?? null;

        if (
            $formId <= 0
            || !is_string($relativePath)
            || preg_match(
                '~^' . $formId . '/[a-f0-9-]{36}\.docx$~D',
                $relativePath
            ) !== 1
        ) {
            throw new RuntimeException(
                'Недопустимый путь шаблона.'
            );
        }

        $disk = Storage::disk('print_templates');

        if (!$disk->exists($relativePath)) {
            throw new RuntimeException(
                "Шаблон формы {$formCode} не найден."
            );
        }

        $previousEscaping = Settings::isOutputEscapingEnabled();
        Settings::setOutputEscapingEnabled(true);

        $outputPath = null;

        try {
            $processor = new TemplateProcessor(
                $disk->path($relativePath)
            );

            /*
             * У zn обе таблицы обязательны.
             *
             * У sch и sch_def таблицы обрабатываем,
             * только если их маркеры присутствуют в шаблоне.
             */
            $this->fillTables(
                $processor,
                $context,
                $formCode
            );

            $imageMarkers = [
                'company_logo',
                'company_signature',
                'company_stamp',
            ];

            /*
             * Логотип пока не подключаем:
             * не меняем работающую вёрстку этим шагом.
             */
            $this->logoApplier->apply(
                $processor,
                $legalEntityId,
                $withLogo
            );

            $facsimileImages = $this->facsimileApplier->apply(
                $processor,
                $legalEntityId,
                $withFacsimile
            );

            foreach ($placeholders as $marker => $value) {
                if (in_array($marker, $imageMarkers, true)) {
                    continue;
                }

                if (!is_scalar($value)) {
                    throw new RuntimeException(
                        "Некорректное значение маркера {$marker}."
                    );
                }

                $processor->setValue(
                    $marker,
                    (string) $value
                );
            }

            $remaining = array_values(array_unique(
                $processor->getVariables()
            ));

            if ($remaining !== []) {
                throw new RuntimeException(
                    "В форме {$formCode} остались маркеры: "
                    . implode(', ', $remaining)
                );
            }

            $directory = storage_path(
                'app/private/print-form-previews'
            );

            if (
                !is_dir($directory)
                && !mkdir($directory, 0700, true)
                && !is_dir($directory)
            ) {
                throw new RuntimeException(
                    'Не удалось создать каталог тестовых документов.'
                );
            }

            $outputPath = $directory
                . DIRECTORY_SEPARATOR
                . 'TEST_'
                . $formCode
                . '_'
                . Str::uuid()
                . '.docx';

            $processor->saveAs($outputPath);

            /*
             * Особенно важно на Windows:
             * освобождаем PHPWord до повторного открытия ZIP.
             */
            unset($processor);
            gc_collect_cycles();

            clearstatcache(true, $outputPath);

            if (
                !is_file($outputPath)
                || filesize($outputPath) === 0
            ) {
                throw new RuntimeException(
                    'Тестовый DOCX не создан.'
                );
            }

            /*
             * Выделение строк выполняется после сохранения DOCX,
             * но перед финализацией факсимиле.
             */
            $boldRowTokens = $context['bold_row_tokens'] ?? [];

            if (!is_array($boldRowTokens)) {
                throw new RuntimeException(
                    'Некорректные параметры выделения строк.'
                );
            }

            if ($boldRowTokens !== []) {
                $unstyledPath = $outputPath;

                $outputPath = app(
                    DocxRowEmphasisApplier::class
                )->apply(
                        $unstyledPath,
                        $boldRowTokens
                    );

                if (
                    $outputPath !== $unstyledPath
                    && !@unlink($unstyledPath)
                ) {
                    report(new RuntimeException(
                        'Не удалось удалить промежуточный DOCX: '
                        . $unstyledPath
                    ));
                }
            }
            $originalPath = $outputPath;

            $outputPath = $this->facsimileApplier->finalize(
                $originalPath,
                $facsimileImages
            );

            if (
                $outputPath !== $originalPath
                && !@unlink($originalPath)
            ) {
                report(new RuntimeException(
                    'Не удалось удалить промежуточный DOCX: '
                    . $originalPath
                ));
            }

            return $outputPath;
        } catch (Throwable $error) {
            if (
                $outputPath !== null
                && is_file($outputPath)
            ) {
                @unlink($outputPath);
            }

            throw $error;
        } finally {
            Settings::setOutputEscapingEnabled(
                $previousEscaping
            );
        }
    }

    private function fillTables(
        TemplateProcessor $processor,
        array $context,
        string $formCode
    ): void {
        /*
         * Стандартные таблицы:
         *
         * ds:
         *   id_sp → id_sp, SparePart
         *   num   → num, Work
         *
         * hda:
         *   id_row → id_row, PartName, Work
         *
         * pzn:
         *   SparePart → строки запчастей
         *   work_name → строки работ
         */
        $standardTables = $context['rows'] ?? [];

        if (!is_array($standardTables)) {
            throw new RuntimeException(
                "Некорректное описание таблиц формы {$formCode}."
            );
        }

        $requiredAnchors = match ($formCode) {
            'ds', 'rv' => ['id_sp', 'num'],
            'hda' => ['id_row'],
            'pzn' => ['SparePart', 'work_name'],
            default => [],
        };

        if ($standardTables !== [] || $requiredAnchors !== []) {
            $definedAnchors = [];

            foreach ($standardTables as $table) {
                if (
                    !is_array($table)
                    || !is_string($table['anchor'] ?? null)
                    || trim($table['anchor']) === ''
                    || !is_array($table['rows'] ?? null)
                ) {
                    throw new RuntimeException(
                        "Некорректная таблица формы {$formCode}."
                    );
                }

                $anchor = $table['anchor'];

                if (in_array($anchor, $definedAnchors, true)) {
                    throw new RuntimeException(
                        "В контексте {$formCode} повторяется "
                        . "таблица {$anchor}."
                    );
                }

                $definedAnchors[] = $anchor;
            }

            foreach ($requiredAnchors as $anchor) {
                if (!in_array($anchor, $definedAnchors, true)) {
                    throw new RuntimeException(
                        "Для формы {$formCode} не подготовлена "
                        . "таблица {$anchor}."
                    );
                }
            }

            foreach ($standardTables as $table) {
                $this->fillOneTable(
                    processor: $processor,
                    formCode: $formCode,
                    anchor: $table['anchor'],
                    rows: $table['rows']
                );
            }

            /*
             * Эти таблицы уже обработаны.
             * Повторно через details их не заполняем.
             */
            return;
        }

        /*
         * Существующий формат таблиц счётного комплекта.
         * Сохраняем совместимость с zn.
         */
        $variables = $processor->getVariables();

        $tables = [
            'SparePart' => 'parts',
            'work_name' => 'works',
        ];

        $requiresDetails = $formCode === 'zn';

        foreach (array_keys($tables) as $anchor) {
            if (in_array($anchor, $variables, true)) {
                $requiresDetails = true;
            }
        }

        if (!$requiresDetails) {
            return;
        }

        $details = $context['details'] ?? null;

        if (
            !is_array($details)
            || ($details['rows_ready'] ?? false) !== true
        ) {
            throw new RuntimeException(
                "Не подготовлены таблицы формы {$formCode}."
            );
        }

        foreach ($tables as $anchor => $key) {
            $hasAnchor = in_array(
                $anchor,
                $processor->getVariables(),
                true
            );

            if (!$hasAnchor) {
                if ($formCode === 'zn') {
                    throw new RuntimeException(
                        "В шаблоне zn нет маркера {$anchor}."
                    );
                }

                continue;
            }

            $rows = $details[$key] ?? null;

            if (!is_array($rows)) {
                throw new RuntimeException(
                    "Не подготовлены строки {$key} "
                    . "для формы {$formCode}."
                );
            }

            $this->fillOneTable(
                processor: $processor,
                formCode: $formCode,
                anchor: $anchor,
                rows: $rows
            );
        }
    }
    private function fillOneTable(
        TemplateProcessor $processor,
        string $formCode,
        string $anchor,
        array $rows
    ): void {
        if (
            !in_array(
                $anchor,
                $processor->getVariables(),
                true
            )
        ) {
            throw new RuntimeException(
                "В шаблоне {$formCode} отсутствует "
                . "якорь таблицы {$anchor}."
            );
        }

        /*
         * Удаляем всю строку-макет вместе с её маркерами.
         * Очистить только якорь недостаточно.
         */
        if ($rows === []) {
            $processor->cloneRow($anchor, 0);

            return;
        }

        $preparedRows = [];

        foreach (array_values($rows) as $index => $row) {
            if (!is_array($row)) {
                throw new RuntimeException(
                    "Некорректная строка таблицы {$anchor} "
                    . "формы {$formCode}."
                );
            }

            if (!array_key_exists($anchor, $row)) {
                throw new RuntimeException(
                    'В строке '
                    . ($index + 1)
                    . " таблицы {$anchor} отсутствует "
                    . "значение якоря."
                );
            }

            $prepared = [];

            foreach ($row as $marker => $value) {
                if (
                    !is_string($marker)
                    || $marker === ''
                    || (!is_scalar($value) && $value !== null)
                ) {
                    throw new RuntimeException(
                        "Некорректное значение строки "
                        . "в таблице {$anchor} формы {$formCode}."
                    );
                }

                $prepared[$marker] = $value === null
                    ? ''
                    : (string) $value;
            }

            $preparedRows[] = $prepared;
        }

        $processor->cloneRowAndSetValues(
            $anchor,
            $preparedRows
        );
    }
}