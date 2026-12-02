<?php

namespace App\Services\PrintForms;

use InvalidArgumentException;

class RubleAmountWords
{
    /**
     * Принимает целые копейки.
     *
     * Пример:
     * 22680000 →
     * Двести двадцать шесть тысяч восемьсот рублей 00 копеек
     */
    public function format(int $kopecks): string
    {
        if ($kopecks < 0 || $kopecks > 99_999_999_999_999) {
            throw new InvalidArgumentException(
                'Сумма выходит за допустимый диапазон.'
            );
        }

        $rubles = intdiv($kopecks, 100);
        $coins = $kopecks % 100;

        $text = $this->integerWords($rubles)
            . ' '
            . $this->plural(
                $rubles,
                ['рубль', 'рубля', 'рублей']
            )
            . ' '
            . str_pad(
                (string) $coins,
                2,
                '0',
                STR_PAD_LEFT
            )
            . ' '
            . $this->plural(
                $coins,
                ['копейка', 'копейки', 'копеек']
            );

        return mb_strtoupper(
            mb_substr($text, 0, 1, 'UTF-8'),
            'UTF-8'
        ) . mb_substr($text, 1, null, 'UTF-8');
    }

    private function integerWords(int $number): string
    {
        if ($number === 0) {
            return 'ноль';
        }

        $groups = [
            [
                'names' => null,
                'feminine' => false,
            ],
            [
                'names' => ['тысяча', 'тысячи', 'тысяч'],
                'feminine' => true,
            ],
            [
                'names' => ['миллион', 'миллиона', 'миллионов'],
                'feminine' => false,
            ],
            [
                'names' => ['миллиард', 'миллиарда', 'миллиардов'],
                'feminine' => false,
            ],
        ];

        $result = [];
        $index = 0;

        while ($number > 0) {
            $group = $number % 1000;

            if ($group > 0) {
                $definition = $groups[$index];

                $text = $this->groupWords(
                    $group,
                    $definition['feminine']
                );

                if ($definition['names'] !== null) {
                    $text .= ' ' . $this->plural(
                        $group,
                        $definition['names']
                    );
                }

                array_unshift($result, $text);
            }

            $number = intdiv($number, 1000);
            $index++;
        }

        return implode(' ', $result);
    }

    private function groupWords(
        int $number,
        bool $feminine
    ): string {
        $hundreds = [
            1 => 'сто',
            2 => 'двести',
            3 => 'триста',
            4 => 'четыреста',
            5 => 'пятьсот',
            6 => 'шестьсот',
            7 => 'семьсот',
            8 => 'восемьсот',
            9 => 'девятьсот',
        ];

        $teens = [
            10 => 'десять',
            11 => 'одиннадцать',
            12 => 'двенадцать',
            13 => 'тринадцать',
            14 => 'четырнадцать',
            15 => 'пятнадцать',
            16 => 'шестнадцать',
            17 => 'семнадцать',
            18 => 'восемнадцать',
            19 => 'девятнадцать',
        ];

        $tens = [
            2 => 'двадцать',
            3 => 'тридцать',
            4 => 'сорок',
            5 => 'пятьдесят',
            6 => 'шестьдесят',
            7 => 'семьдесят',
            8 => 'восемьдесят',
            9 => 'девяносто',
        ];

        $units = [
            1 => $feminine ? 'одна' : 'один',
            2 => $feminine ? 'две' : 'два',
            3 => 'три',
            4 => 'четыре',
            5 => 'пять',
            6 => 'шесть',
            7 => 'семь',
            8 => 'восемь',
            9 => 'девять',
        ];

        $words = [];

        $hundred = intdiv($number, 100);

        if ($hundred > 0) {
            $words[] = $hundreds[$hundred];
        }

        $remainder = $number % 100;

        if ($remainder >= 10 && $remainder <= 19) {
            $words[] = $teens[$remainder];
        } else {
            $ten = intdiv($remainder, 10);
            $unit = $remainder % 10;

            if ($ten > 0) {
                $words[] = $tens[$ten];
            }

            if ($unit > 0) {
                $words[] = $units[$unit];
            }
        }

        return implode(' ', $words);
    }

    private function plural(
        int $number,
        array $forms
    ): string {
        $lastTwo = $number % 100;

        if ($lastTwo >= 11 && $lastTwo <= 14) {
            return $forms[2];
        }

        return match ($number % 10) {
            1 => $forms[0],
            2, 3, 4 => $forms[1],
            default => $forms[2],
        };
    }
}