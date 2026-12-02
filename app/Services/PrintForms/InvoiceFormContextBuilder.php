<?php

namespace App\Services\PrintForms;

use RuntimeException;

class InvoiceFormContextBuilder
{
    public function __construct(
        private RepairInvoiceAmountsBuilder $amountsBuilder,
        private RubleAmountWords $amountWords,
        private InvoiceRequisitesBuilder $requisitesBuilder,
        private InsuranceCalculationSummaryService $calculationSummary,
        private RepairOrderDetailsBuilder $orderDetailsBuilder
    ) {
    }

    public function build(
        array $source,
        ?string $documentDate = null
    ): array {
        $documentDate ??= now()->format('Y-m-d');

        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $documentDate
        );

        if (
            $date === false
            || $date->format('Y-m-d') !== $documentDate
        ) {
            throw new RuntimeException(
                'Дата документа должна быть действительной датой '
                . 'в формате YYYY-MM-DD.'
            );
        }

        $formattedDate = $date->format('d.m.Y');

        $mainNumber = $this->requiredNumber(
            $source,
            'main'
        );

        /*
         * Согласованные суммы ремонта.
         * Не пересчитываются из детализации калькуляции.
         */
        $repairAmounts = $this->amountsBuilder->build(
            $source,
            'repair'
        );

        $repairPlaceholders = array_merge(
            $repairAmounts['placeholders'],
            [
                'sch_number' => $mainNumber,
            ]
        );

        $forms = [
            'sch' => [
                'template' => $this->requiredTemplate(
                    $source,
                    'sch'
                ),
                'amounts' => $repairAmounts,
                'placeholders' => $repairPlaceholders,
            ],

            'zn' => [
                'template' => $this->requiredTemplate(
                    $source,
                    'zn'
                ),
                'amounts' => $repairAmounts,
                'placeholders' => $repairPlaceholders,
            ],
        ];

        /*
         * Дефектовка — отдельные согласованные суммы
         * и отдельный номер документа.
         */
        if (($source['include_defect'] ?? false) === true) {
            $approved = $source['finance']['approved'] ?? [];

            if (
                ($approved['is_split'] ?? null) !== true
                || !is_int($approved['defect'] ?? null)
                || $approved['defect'] <= 0
            ) {
                throw new RuntimeException(
                    'Нельзя включить sch_def: '
                    . 'не определена положительная '
                    . 'согласованная сумма дефектовки.'
                );
            }

            $defectNumber = $this->requiredNumber(
                $source,
                'defect'
            );

            $defectAmounts = $this->amountsBuilder->build(
                $source,
                'defect'
            );

            $forms['sch_def'] = [
                'template' => $this->requiredTemplate(
                    $source,
                    'sch_def'
                ),

                'amounts' => $defectAmounts,

                'placeholders' => array_merge(
                    $defectAmounts['placeholders'],
                    [
                        'sch_number' => $defectNumber,
                        'sch_def_number' => $defectNumber,
                    ]
                ),
            ];
        }

        /*
         * Итоги калькуляции СК:
         * ненулевые значения estimate имеют приоритет,
         * иначе используются суммы строк.
         */
        $calculation = $this->calculationSummary->build(
            $source
        );

        $detailPlaceholders = [
            /*
             * Историческое имя маркера.
             * Сервис уже выбрал сумму для ОСАГО или КАСКО.
             */
            'price_sp_full' => $this->formatMoney(
                $calculation['totals']['parts']
            ),

            'price_repair' => $this->formatMoney(
                $calculation['totals']['repair']
            ),

            'price_paint' => $this->formatMoney(
                $calculation['totals']['paint']
            ),

            'price_zip' => $this->formatMoney(
                $calculation['totals']['materials']
            ),
        ];

        /*
         * Повторяемые строки запчастей и работ.
         * Вызываем сборщик только один раз.
         */
        $orderRows = $this->orderDetailsBuilder->build(
            $source
        );

        $forms['zn']['details'] = [
            'money_unit' => 'kopeck',

            'parts' => $orderRows['parts'],
            'works' => $orderRows['works'],
            'rows_ready' => $orderRows['rows_ready'],

            'totals' => $calculation['totals'],
            'selection' => $calculation['selection'],
            'row_summary' => $calculation['rows'],

            'placeholders' => $detailPlaceholders,

            'warnings' => array_merge(
                $calculation['warnings'],
                $orderRows['warnings']
            ),
        ];

        /*
         * Добавляем только итоговые маркеры калькуляции.
         *
         * amount_net, nds, summ_nds здесь не меняются.
         * Маркеры повторяемых строк остаются в details.
         */
        $forms['zn']['placeholders'] = array_merge(
            $forms['zn']['placeholders'],
            $detailPlaceholders
        );

        $requisites = $this->requisitesBuilder->build(
            $source
        );

        foreach ($forms as $code => $context) {
            $forms[$code]['document_date'] = $documentDate;

            $forms[$code]['placeholders'] = array_merge(
                $requisites,
                $context['placeholders'],
                [
                    'Date' => $formattedDate,

                    /*
                     * Прописью — согласованный итог
                     * конкретного счёта с НДС.
                     */
                    'summ_str' => $this->amountWords->format(
                        $context['amounts']['gross']
                    ),
                ]
            );
        }

        return $forms;
    }

    /**
     * Целые копейки → строка для Word.
     * Без преобразования во float.
     */
    private function formatMoney(int $kopecks): string
    {
        if ($kopecks < 0) {
            throw new RuntimeException(
                'Стоимость калькуляции не может быть отрицательной.'
            );
        }

        $rubles = preg_replace(
            '/\B(?=(\d{3})+(?!\d))/',
            ' ',
            (string) intdiv($kopecks, 100)
        );

        return $rubles
            . ','
            . str_pad(
                (string) ($kopecks % 100),
                2,
                '0',
                STR_PAD_LEFT
            );
    }

    private function requiredNumber(
        array $source,
        string $key
    ): string {
        $number = $source['numbers'][$key] ?? null;

        if (!is_string($number) || trim($number) === '') {
            throw new RuntimeException(
                "Не подготовлен номер документа: {$key}."
            );
        }

        return $number;
    }

    private function requiredTemplate(
        array $source,
        string $code
    ): array {
        $template = $source['templates'][$code] ?? null;

        if (!is_array($template)) {
            throw new RuntimeException(
                "Не выбран шаблон {$code}."
            );
        }

        return $template;
    }
}