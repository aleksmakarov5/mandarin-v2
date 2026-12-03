<?php

namespace App\Services\PrintForms;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PznPartsReportContextBuilder
{
    public function attachments(
        array $source,
        array $pzn,
        string $documentDate
    ): array {
        $insuranceId = (int) (
            $source['insurance_company_id']
            ?? $source['insurance']['id']
            ?? 0
        );

        if ($insuranceId <= 0) {
            throw new RuntimeException(
                'Для приложения к ПЗН не определена СК.'
            );
        }

        $enabled = DB::table('insurance_companies')
            ->where('id', $insuranceId)
            ->value('pzn_parts_report_enabled');

        if (!(bool) $enabled) {
            return [];
        }

        $diskName = (string) config(
            'pzn_parts_report.template_disk'
        );

        $path = (string) config(
            'pzn_parts_report.template_path'
        );

        if (
            $diskName !== 'print_templates'
            || $path !== 'xlsx/ingosstrakh/parts-v1.xlsx'
        ) {
            throw new RuntimeException(
                'Недопустимый путь XLSX-шаблона ПЗН.'
            );
        }

        $disk = Storage::disk($diskName);

        if (!$disk->exists($path)) {
            throw new RuntimeException(
                'Не установлен утверждённый XLSX-шаблон '
                . 'приложения к ПЗН.'
            );
        }

        $sha256 = hash_file(
            'sha256',
            $disk->path($path)
        );

        if (!is_string($sha256)) {
            throw new RuntimeException(
                'Не удалось проверить XLSX-шаблон.'
            );
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $documentDate
        );

        if (
            $date === false
            || $date->format('Y-m-d') !== $documentDate
        ) {
            throw new RuntimeException(
                'Некорректная дата XLSX.'
            );
        }

        $number = trim((string) (
            $pzn['placeholders']['number'] ?? ''
        ));

        if ($number === '') {
            throw new RuntimeException(
                'Не подготовлен номер ПЗН '
                . 'для Excel-приложения.'
            );
        }

        $parts = $source['parts'] ?? null;

        if (!is_array($parts)) {
            throw new RuntimeException(
                'Не подготовлен список запчастей для Excel.'
            );
        }

        $fields = config('pzn_parts_report.fields');

        if (!is_array($fields)) {
            throw new RuntimeException(
                'Не настроен раздел pzn_parts_report.fields.'
            );
        }

        foreach ([
            'rsa',
            'original',
            'analogue',
            'used',
            'catalog',
            'name',
        ] as $key) {
            if (
                !is_string($fields[$key] ?? null)
                || trim($fields[$key]) === ''
            ) {
                throw new RuntimeException(
                    "Не настроено поле pzn_parts_report.fields.{$key}."
                );
            }
        }

        $rows = [];

        foreach ($parts as $part) {
            if (!is_array($part)) {
                throw new RuntimeException(
                    'Некорректная строка запчасти.'
                );
            }

            /*
             * СНАЧАЛА отбор:
             *
             * 1. Мелкие детали исключаются.
             * 2. Включаются только детали, у которых
             *    price_pzn отличается от price_ic.
             *
             * До этой проверки выбор МРК не читаем.
             */
            if (!$this->includePartInReport($part)) {
                continue;
            }

            /*
             * Только для включённых деталей
             * распознаём выбранный вариант МРК.
             */
            $kind = $this->selection($part);

            /*
             * Для варианта СТО используем price_pzn.
             * Старое price_sto не используется.
             */
            $selectedField = $kind === 'sto'
                ? 'price_pzn'
                : $fields[$kind];

            $selected = $this->money(
                $this->required($part, $selectedField),
                $selectedField
            );

            /*
             * Источник столбца РСА остаётся отдельной
             * настройкой утверждённого отчёта.
             *
             * Он не определяет отбор строк:
             * отбор всегда price_pzn != price_ic.
             */
            $rsa = $this->money(
                $this->required($part, $fields['rsa']),
                $fields['rsa']
            );

            $originalRaw = $this->required(
                $part,
                $fields['original']
            );

            $original = (
                $originalRaw === null
                || (
                    is_string($originalRaw)
                    && trim($originalRaw) === ''
                )
            )
                ? null
                : $this->money(
                    $originalRaw,
                    $fields['original']
                );

            $rows[] = [
                'catalog' => (string) $this->required(
                    $part,
                    $fields['catalog']
                ),

                'name' => (string) $this->required(
                    $part,
                    $fields['name']
                ),

                'rsa' => $rsa,

                /*
                 * Как в исходной форме:
                 * алгоритм среднего рынка не задан.
                 */
                'market' => 0,

                'original' => $original,
                'selected' => $selected,
                'selection_kind' => $kind,
            ];
        }

        return [
            'pzn_parts_report' => [
                'format' => 'xlsx',

                'title' => 'Таблица запчастей к ПЗН № '
                    . $number
                    . ' от '
                    . $date->format('d.m.Y'),

                'document_date' => $documentDate,

                'template' => [
                    'disk' => $diskName,
                    'path' => $path,
                    'sha256' => $sha256,
                ],

                'report_rows' => $rows,
            ],
        ];
    }

    private function includePartInReport(array $part): bool
    {
        /*
         * Мелкие детали исключаем до чтения сумм
         * и распознавания МРК.
         */
        if ((int) ($part['is_small_parts'] ?? 0) === 1) {
            return false;
        }

        $id = $part['id'] ?? '?';

        $pzn = $this->money(
            $this->required($part, 'price_pzn'),
            "spare_parts#{$id}.price_pzn"
        );

        $insurance = $this->money(
            $this->required($part, 'price_ic'),
            "spare_parts#{$id}.price_ic"
        );

        /*
         * Проверяем только отличие сумм.
         * Отдельного условия price_pzn != 0 нет.
         */
        return $pzn !== $insurance;
    }

    private function selection(array $part): string
    {
        /*
         * selected_price содержит числовой код.
         * Используем его только при явно заданном
         * соответствии в selection_codes.
         */
        $codes = config(
            'pzn_parts_report.selection_codes',
            []
        );

        if (!is_array($codes)) {
            throw new RuntimeException(
                'Некорректный словарь '
                . 'pzn_parts_report.selection_codes.'
            );
        }

        $rawCode = $part['selected_price'] ?? null;

        if (!is_scalar($rawCode) && $rawCode !== null) {
            throw new RuntimeException(
                'Некорректный selected_price.'
            );
        }

        $code = trim((string) $rawCode);

        if (
            $code !== ''
            && array_key_exists($code, $codes)
        ) {
            $kind = $codes[$code];

            if (
                !in_array(
                    $kind,
                    ['original', 'analogue', 'used', 'sto'],
                    true
                )
            ) {
                throw new RuntimeException(
                    'Некорректный словарь selected_price.'
                );
            }

            return $kind;
        }

        /*
         * selected_mrk содержит текстовый вариант.
         * Не приводим его к числу.
         */
        $rawText = $part['selected_mrk'] ?? null;

        if (!is_scalar($rawText) && $rawText !== null) {
            throw new RuntimeException(
                'Некорректный selected_mrk.'
            );
        }

        $text = mb_strtolower(
            trim((string) $rawText),
            'UTF-8'
        );

        $text = str_replace(
            ['ё', '／'],
            ['е', '/'],
            $text
        );

        $text = preg_replace('/\s+/u', ' ', $text);

        if (!is_string($text)) {
            throw new RuntimeException(
                'Некорректная кодировка selected_mrk.'
            );
        }

        if (
            preg_match(
                '~б[\s/._-]*у|бывш|\bused\b~u',
                $text
            )
        ) {
            return 'used';
        }

        if (
            str_contains($text, 'аналог')
            || str_contains($text, 'analogue')
        ) {
            return 'analogue';
        }

        if (
            preg_match(
                '~(^|[\s(])стоа?(?=$|[\s)])~u',
                $text
            )
        ) {
            return 'sto';
        }

        if (
            str_contains($text, 'ориг')
            || str_contains($text, 'original')
        ) {
            return 'original';
        }

        throw new RuntimeException(
            'Не распознан выбор МРК для запчасти ID '
            . (string) ($part['id'] ?? '?')
            . '. Деталь включена в Excel, поскольку '
            . 'цена ПЗН отличается от цены СК. '
            . 'Проверьте selected_mrk или настройте selection_codes.'
        );
    }

    private function required(
        array $part,
        string $field
    ): mixed {
        if (!array_key_exists($field, $part)) {
            throw new RuntimeException(
                "В исходных данных Excel отсутствует поле {$field}. "
                . 'Проверьте источник данных и pzn_parts_report.fields.'
            );
        }

        return $part[$field];
    }

    private function money(
        mixed $value,
        string $field
    ): int {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new RuntimeException(
                    "Некорректная сумма {$field}."
                );
            }

            $value = number_format(
                $value,
                2,
                '.',
                ''
            );
        }

        if (!is_scalar($value) || is_bool($value)) {
            throw new RuntimeException(
                "Некорректная сумма {$field}."
            );
        }

        $text = str_replace(
            [' ', "\u{00A0}", "\u{202F}", ','],
            ['', '', '', '.'],
            trim((string) $value)
        );

        if (
            !preg_match(
                '/^([0-9]{1,13})(?:\.([0-9]{1,2}))?$/D',
                $text,
                $matches
            )
        ) {
            throw new RuntimeException(
                "Некорректная сумма в {$field}; "
                . 'ожидаются рубли с точностью до копеек.'
            );
        }

        return ((int) $matches[1] * 100)
            + (int) str_pad(
                $matches[2] ?? '',
                2,
                '0',
                STR_PAD_RIGHT
            );
    }
}