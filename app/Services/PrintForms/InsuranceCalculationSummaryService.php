<?php

namespace App\Services\PrintForms;

use RuntimeException;

class InsuranceCalculationSummaryService
{


    /**
     * Входные суммы БД — рубли.
     * Все суммы результата — целые копейки.
     *
     * Не сохраняет итоги и не изменяет исходные данные.
     */
    public function build(array $source): array
    {
        foreach (['application', 'estimate', 'parts', 'works'] as $section) {
            if (!is_array($source[$section] ?? null)) {
                throw new RuntimeException(
                    "Не подготовлен раздел калькуляции: {$section}."
                );
            }
        }

        $application = $source['application'];
        $estimate = $source['estimate'];

        $lossType = match ($application['ub_type'] ?? null) {
            0, '0', false => 'osago',
            1, '1', true => 'casco',
            default => throw new RuntimeException(
                'Неизвестный тип убытка дела. Ожидается 0 или 1.'
            ),
        };

        $partsField = $lossType === 'casco'
            ? 'price_ic_half'
            : 'price_ic';

        $estimatePartsField = $lossType === 'casco'
            ? 'price_sp_half'
            : 'price_sp_full';

        $partsTotal = 0;
        $repairTotal = 0;
        $paintTotal = 0;

        $repairCount = 0;
        $paintCount = 0;

        foreach ($source['parts'] as $part) {
            if (!is_array($part)) {
                throw new RuntimeException(
                    'Некорректная строка запчасти.'
                );
            }

            /*
             * Поле содержит сумму строки.
             * Дополнительно на count не умножаем.
             */
            $partsTotal = $this->add(
                $partsTotal,
                $this->toCents(
                    $part[$partsField] ?? null,
                    "spare_parts#"
                    . ($part['id'] ?? '?')
                    . ".{$partsField}"
                )
            );
        }

        foreach ($source['works'] as $work) {
            if (!is_array($work)) {
                throw new RuntimeException(
                    'Некорректная строка работы.'
                );
            }

            $amount = $this->toCents(
                $work['sum_sk'] ?? null,
                'works#' . ($work['id'] ?? '?') . '.sum_sk'
            );

            if ($this->isPaint($work)) {
                $paintTotal = $this->add($paintTotal, $amount);
                $paintCount++;
            } else {
                $repairTotal = $this->add($repairTotal, $amount);
                $repairCount++;
            }
        }

        $parts = $this->resolve(
            $estimate,
            $estimatePartsField,
            $partsTotal,
            "spare_parts.{$partsField}"
        );

        $repair = $this->resolve(
            $estimate,
            'price_repair',
            $repairTotal,
            'works.sum_sk:repair'
        );

        $paint = $this->resolve(
            $estimate,
            'price_paint',
            $paintTotal,
            'works.sum_sk:paint'
        );

        $materials = $this->toCents(
            $estimate['price_zip'] ?? null,
            'estimates.price_zip'
        );

        $worksTotal = $this->add(
            $repair['amount'],
            $paint['amount']
        );

        $warnings = [];

        foreach ([
            'Запчасти' => $parts,
            'Восстановительные работы' => $repair,
            'Окрасочные работы' => $paint,
        ] as $label => $item) {
            if ($item['has_difference']) {
                $warnings[] =
                    "{$label}: сохранённый итог сметы "
                    . 'отличается от суммы строк. '
                    . 'Использован сохранённый итог.';
            }
        }

        $storedWorksTotal = $this->toCents(
            $estimate['price_work'] ?? null,
            'estimates.price_work'
        );

        if (
            $storedWorksTotal !== 0
            && $storedWorksTotal !== $worksTotal
        ) {
            $warnings[] =
                'estimates.price_work отличается от суммы '
                . 'выбранных итогов восстановительных '
                . 'и окрасочных работ. '
                . 'Использована сумма двух категорий.';
        }

        return [
            'money_unit' => 'kopeck',
            'loss_type' => $lossType,

            'totals' => [
                'parts' => $parts['amount'],
                'repair' => $repair['amount'],
                'paint' => $paint['amount'],
                'works' => $worksTotal,
                'materials' => $materials,

                /*
                 * Арифметический итог калькуляции.
                 * Не является согласованной суммой счёта.
                 */
                'calculation' => $this->add(
                    $this->add($parts['amount'], $worksTotal),
                    $materials
                ),
            ],

            'selection' => [
                'parts' => $parts,
                'repair' => $repair,
                'paint' => $paint,

                'materials' => [
                    'amount' => $materials,
                    'source' => 'estimates.price_zip',
                ],
            ],

            'rows' => [
                'parts_count' => count($source['parts']),
                'repair_count' => $repairCount,
                'paint_count' => $paintCount,

                'parts_total' => $partsTotal,
                'repair_total' => $repairTotal,
                'paint_total' => $paintTotal,
            ],

            'stored_works_total' => $storedWorksTotal,
            'warnings' => $warnings,
        ];
    }

    private function resolve(
        array $estimate,
        string $field,
        int $rowsTotal,
        string $rowsSource
    ): array {
        $stored = $this->toCents(
            $estimate[$field] ?? null,
            "estimates.{$field}"
        );

        $useEstimate = $stored !== 0;

        return [
            'amount' => $useEstimate ? $stored : $rowsTotal,

            'source' => $useEstimate
                ? "estimates.{$field}"
                : $rowsSource,

            'estimate_amount' => $stored,
            'rows_amount' => $rowsTotal,

            'has_difference' => $useEstimate
                && $stored !== $rowsTotal,
        ];
    }

    private function isPaint(array $work): bool
    {
        /*
         * Сначала используем явный флаг.
         * Если он отсутствует — категорию работы.
         */
        if (
            array_key_exists('is_paint', $work)
            && $work['is_paint'] !== null
        ) {
            return match ($work['is_paint']) {
                1, '1', true => true,
                0, '0', false => false,

                default => throw new RuntimeException(
                    'Некорректный is_paint у работы #'
                    . ($work['id'] ?? '?')
                ),
            };
        }

        $category = strtolower(trim(
            (string) ($work['work_category'] ?? '')
        ));

        return match ($category) {
            'paint' => true,
            'repair' => false,

            default => throw new RuntimeException(
                'Нельзя определить категорию работы #'
                . ($work['id'] ?? '?')
                . ': заполните is_paint или work_category.'
            ),
        };
    }

    private function toCents(
        mixed $value,
        string $field
    ): int {
        /*
         * Незаданные суммы считаем нулевыми.
         * Некорректные значения не маскируем под ноль.
         */
        if ($value === null || $value === '') {
            return 0;
        }

        if (!is_string($value) && !is_int($value)) {
            throw new RuntimeException(
                "Ожидается точное десятичное значение: {$field}."
            );
        }

        $text = trim((string) $value);

        /*
         * До 12 цифр в рублёвой части.
         * Вычисления выполняются без float.
         */
        if (
            preg_match(
                '/^([0-9]{1,12})(?:\.([0-9]{1,2}))?$/D',
                $text,
                $matches
            ) !== 1
        ) {
            throw new RuntimeException(
                "Некорректная денежная сумма: {$field}."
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

    private function add(int $left, int $right): int
    {
        if ($right > PHP_INT_MAX - $left) {
            throw new RuntimeException(
                'Сумма калькуляции превышает допустимый диапазон.'
            );
        }

        return $left + $right;
    }
}