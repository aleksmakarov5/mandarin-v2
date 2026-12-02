<?php

namespace App\Services\PrintForms;

use RuntimeException;

class RepairOrderDetailsBuilder
{
    /**
     * Только повторяемые строки заказ-наряда.
     *
     * Итоги estimate и согласованные суммы счёта
     * здесь не рассчитываются и не изменяются.
     */
    public function build(array $source): array
    {
        if (
            !is_array($source['application'] ?? null)
            || !is_array($source['parts'] ?? null)
            || !is_array($source['works'] ?? null)
        ) {
            throw new RuntimeException(
                'Не подготовлены исходные строки заказ-наряда.'
            );
        }

        $partsField = match (
        $source['application']['ub_type'] ?? null
        ) {
            0, '0', false => 'price_ic',
            1, '1', true => 'price_ic_half',

            default => throw new RuntimeException(
                'Не определён тип убытка для заказ-наряда.'
            ),
        };

        $partsRows = [];
        $worksRows = [];
        $warnings = [];

        foreach ($source['parts'] as $part) {
            $id = $part['id'] ?? '?';

            $amount = $this->decimal(
                $part[$partsField] ?? null,
                2,
                "spare_parts#{$id}.{$partsField}"
            );

            $halfAmount = $this->decimal(
                $part['price_ic_half'] ?? null,
                2,
                "spare_parts#{$id}.price_ic_half"
            );

            $wear = $this->decimal(
                $part['iznos'] ?? null,
                2,
                "spare_parts#{$id}.iznos"
            );

            /*
             * Количество читаем с точностью до 3 знаков.
             * Сумму строки дополнительно на него не умножаем.
             */
            $quantity = $this->decimal(
                $part['count'] ?? null,
                3,
                "spare_parts#{$id}.count"
            );

            $unitPrice = '—';

            if ($quantity > 0) {
                /*
                 * Цена единицы = сумма строки / количество.
                 * Результат округляется до копейки.
                 */
                $unitPriceCents = $this->roundedDivide(
                    $this->multiply($amount, 1000),
                    $quantity
                );

                $unitPrice = $this->format(
                    $unitPriceCents,
                    2
                );

                $recalculated = $this->roundedDivide(
                    $this->multiply($unitPriceCents, $quantity),
                    1000
                );

                if ($recalculated !== $amount) {
                    $warnings[] =
                        "Запчасть #{$id}: округлённая цена "
                        . 'единицы × количество отличается '
                        . 'от суммы строки. Сумма СК сохранена.';
                }
            } else {
                $warnings[] =
                    "Запчасть #{$id}: количество не заполнено "
                    . 'или равно нулю. Цена единицы не рассчитана.';
            }

            $partsRows[] = [
                'SparePart' => $this->text(
                    $part['name'] ?? null
                ),

                'part_number' => $this->text(
                    $part['part_number'] ?? null
                ),

                'count' => $quantity > 0
                    ? $this->formatQuantity($quantity)
                    : '—',

                'price' => $unitPrice,

                'summ' => $this->format($amount, 2),

                'iznos' => $this->format($wear, 2),

                'sum_half' => $this->format($halfAmount, 2),
            ];
        }

        foreach ($source['works'] as $work) {
            $id = $work['id'] ?? '?';

            $amount = $this->decimal(
                $work['sum_sk'] ?? null,
                2,
                "works#{$id}.sum_sk"
            );

            $rate = $this->decimal(
                $work['price'] ?? null,
                2,
                "works#{$id}.price"
            );

            /*
             * Основное поле нормо-часов — count_hours.
             * norm_hours используется только при отсутствии
             * count_hours, но не вместо явно сохранённого нуля.
             */
            $hours = $this->decimal(
                $work['count_hours']
                ?? $work['norm_hours']
                ?? null,
                2,
                "works#{$id}.count_hours"
            );

            if ($hours > 0 && $rate > 0) {
                $calculated = $this->roundedDivide(
                    $this->multiply($rate, $hours),
                    100
                );

                if ($calculated !== $amount) {
                    $warnings[] =
                        "Работа #{$id}: ставка × нормо-часы "
                        . 'отличается от sum_sk. '
                        . 'В строке сохранена сумма СК.';
                }
            } elseif ($amount > 0) {
                $warnings[] =
                    "Работа #{$id}: есть сумма СК, "
                    . 'но не заполнены положительные '
                    . 'ставка или нормо-часы.';
            }

            $worksRows[] = [
                'work_name' => $this->text(
                    $work['name'] ?? null
                ),

                'price_w' => $rate > 0
                    ? $this->format($rate, 2)
                    : '—',

                'count_hours' => $hours > 0
                    ? $this->format($hours, 2)
                    : '—',

                /*
                 * Не заменяем сумму СК произведением
                 * ставки и часов при расхождении.
                 */
                'sum_w' => $this->format($amount, 2),
            ];
        }

        return [
            'parts' => $partsRows,
            'works' => $worksRows,
            'rows_ready' => true,
            'warnings' => $warnings,
        ];
    }

    /**
     * Точная десятичная строка → целое масштабированное число.
     * Например: "0.50", scale=2 → 50.
     *
     * NULL и пустое значение означают ноль.
     * Некорректное значение не маскируем под ноль.
     */
    private function decimal(
        mixed $value,
        int $scale,
        string $field
    ): int {
        if ($value === null || $value === '') {
            return 0;
        }

        if (!is_string($value) && !is_int($value)) {
            throw new RuntimeException(
                "Ожидается точное десятичное значение: {$field}."
            );
        }

        $pattern = '/^([0-9]{1,12})(?:\.([0-9]{1,'
            . $scale
            . '}))?$/D';

        if (
            preg_match(
                $pattern,
                trim((string) $value),
                $matches
            ) !== 1
        ) {
            throw new RuntimeException(
                "Некорректное значение: {$field}."
            );
        }

        $factor = 10 ** $scale;

        return ((int) $matches[1] * $factor)
            + (int) str_pad(
                $matches[2] ?? '',
                $scale,
                '0',
                STR_PAD_RIGHT
            );
    }

    private function multiply(int $left, int $right): int
    {
        if (
            $right > 0
            && $left > intdiv(PHP_INT_MAX, $right)
        ) {
            throw new RuntimeException(
                'Значение строки слишком велико для расчёта.'
            );
        }

        return $left * $right;
    }

    private function roundedDivide(
        int $numerator,
        int $denominator
    ): int {
        $whole = intdiv($numerator, $denominator);
        $remainder = $numerator % $denominator;

        return $whole + (
            $remainder >= intdiv($denominator, 2)
            + ($denominator % 2)
            ? 1
            : 0
        );
    }

    private function format(int $value, int $scale): string
    {
        $factor = 10 ** $scale;

        $whole = preg_replace(
            '/\B(?=(\d{3})+(?!\d))/',
            ' ',
            (string) intdiv($value, $factor)
        );

        return $whole
            . ','
            . str_pad(
                (string) ($value % $factor),
                $scale,
                '0',
                STR_PAD_LEFT
            );
    }

    private function formatQuantity(int $value): string
    {
        return rtrim(
            rtrim($this->format($value, 3), '0'),
            ','
        );
    }

    private function text(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? '—' : $text;
    }
}