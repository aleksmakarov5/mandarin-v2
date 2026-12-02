<?php

namespace App\Services\PrintForms;

use RuntimeException;

class RepairInvoiceAmountsBuilder
{
    /**
     * Вход — результат InvoiceSourceBuilder::build().
     *
     * Денежные расчёты выполняются в целых копейках.
     * Сервис ничего не сохраняет и не меняет в деле.
     */
    public function build(
        array $source,
        string $section = 'repair'
    ): array {
        if (!in_array($section, ['repair', 'defect'], true)) {
            throw new RuntimeException(
                'Неизвестный раздел счёта.'
            );
        }
        $approved = $source['finance']['approved'] ?? null;

        if (!is_array($approved)) {
            throw new RuntimeException(
                'Отсутствует согласованный финансовый расчёт.'
            );
        }

        $rate = $this->nonNegativeInteger(
            $approved,
            'vat_rate'
        );

        $mode = $approved['vat_mode'] ?? null;

        if (!in_array($mode, ['added', 'included'], true)) {
            throw new RuntimeException(
                'Неизвестный режим НДС.'
            );
        }

        if (!is_bool($approved['is_split'] ?? null)) {
            throw new RuntimeException(
                'Не определён режим разделения ремонта и дефектовки.'
            );
        }

        $isSplit = $approved['is_split'];

        if ($isSplit) {
            /*
             * Общий approved.gross содержит ремонт
             * и дефектовку вместе.
             *
             * Для счёта на ремонт используем только repair.
             */
            $entered = $this->nonNegativeInteger(
                $approved,
                $section
            );

            if ($mode === 'added') {
                $net = $entered;

                /*
                 * rate задан в сотых долях процента.
                 * Например: 500 = 5%.
                 */
                $vat = $this->roundedRatio(
                    $entered,
                    $rate,
                    10000
                );

                $gross = $net + $vat;
            } else {
                $gross = $entered;

                $vat = $this->roundedRatio(
                    $gross,
                    $rate,
                    10000 + $rate
                );

                $net = $gross - $vat;
            }

            $basis = 'approved_' . $section;
        } else {
            /*
             * В обычном режиме берём готовые результаты
             * действующего финансового калькулятора.
             *
             * Повторно НДС не начисляем.
             */
            $net = $this->nonNegativeInteger(
                $approved,
                'net'
            );

            $vat = $this->nonNegativeInteger(
                $approved,
                'vat'
            );

            $gross = $this->nonNegativeInteger(
                $approved,
                'gross'
            );

            $basis = 'approved_total';
        }

        if ($gross <= 0) {
            throw new RuntimeException(
                'Сумма счёта на ремонт должна быть больше нуля.'
            );
        }

        if ($net + $vat !== $gross) {
            throw new RuntimeException(
                'Не сходится итог счёта: сумма без НДС + НДС.'
            );
        }

        $withoutVat = ($approved['without_vat'] ?? false) === true;

        if ($withoutVat && ($rate !== 0 || $vat !== 0)) {
            throw new RuntimeException(
                'Противоречивые настройки: «Без НДС» '
                . 'при ненулевой ставке или сумме налога.'
            );
        }

        return [
            'basis' => $basis,
            'is_split' => $isSplit,

            /*
             * Внутренние значения для сверки.
             */
            'money_unit' => 'kopeck',
            'net' => $net,
            'vat' => $vat,
            'gross' => $gross,
            'vat_rate' => $rate,
            'vat_mode' => $mode,

            /*
             * Готовые строковые значения для Word.
             */
            'placeholders' => [
                'amount_net' => $this->formatHundredths($net),
                'nds' => $this->formatHundredths($vat),
                'summ_nds' => $this->formatHundredths($gross),

                'nds_label' => $withoutVat
                    ? 'Без НДС'
                    : 'НДС ' . $this->formatRate($rate) . '%',
            ],
        ];
    }

    private function nonNegativeInteger(
        array $data,
        string $key
    ): int {
        if (
            !array_key_exists($key, $data)
            || !is_int($data[$key])
            || $data[$key] < 0
        ) {
            throw new RuntimeException(
                "Поле approved.{$key} отсутствует "
                . 'или не является неотрицательным целым числом.'
            );
        }

        return $data[$key];
    }

    /**
     * Округление положительного отношения до целого:
     * половина округляется вверх.
     */
    private function roundedRatio(
        int $amount,
        int $multiplier,
        int $divisor
    ): int {
        $half = intdiv($divisor, 2);

        if (
            $multiplier > 0
            && $amount > intdiv(
                PHP_INT_MAX - $half,
                $multiplier
            )
        ) {
            throw new RuntimeException(
                'Сумма слишком велика для расчёта НДС.'
            );
        }

        return intdiv(
            $amount * $multiplier + $half,
            $divisor
        );
    }

    private function formatHundredths(int $value): string
    {
        $whole = (string) intdiv($value, 100);

        $grouped = preg_replace(
            '/\B(?=(\d{3})+(?!\d))/',
            ' ',
            $whole
        );

        return $grouped
            . ','
            . str_pad(
                (string) ($value % 100),
                2,
                '0',
                STR_PAD_LEFT
            );
    }

    private function formatRate(int $rate): string
    {
        return rtrim(
            rtrim(
                $this->formatHundredths($rate),
                '0'
            ),
            ','
        );
    }
}