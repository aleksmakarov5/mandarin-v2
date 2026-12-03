<?php

namespace App\Services\PrintForms;

use DateTimeImmutable;
use RuntimeException;

class FinancialPrintFormContextBuilder
{
    private const CODES = [
        'pzn',
        'avr',
        'upd',
        'upd_def',
    ];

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
        string $code,
        ?string $documentDate = null
    ): array {
        if (!in_array($code, self::CODES, true)) {
            throw new RuntimeException(
                "Финансовая форма {$code} не поддерживается."
            );
        }

        $documentDate ??= now()->format('Y-m-d');

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $documentDate
        );

        if (
            $date === false
            || $date->format('Y-m-d') !== $documentDate
        ) {
            throw new RuntimeException(
                'Дата документа должна быть в формате YYYY-MM-DD.'
            );
        }

        $isDefect = $code === 'upd_def';

        $amounts = $this->amountsBuilder->build(
            $source,
            $isDefect ? 'defect' : 'repair'
        );

        $number = $this->documentNumber(
            $source,
            $isDefect ? 'defect' : 'main'
        );

        $placeholders = array_merge(
            $this->commonPlaceholders(
                $source,
                $date,
                $number
            ),
            $amounts['placeholders'] ?? []
        );

        if ($code === 'pzn') {
            return $this->buildPzn(
                $source,
                $date,
                $number,
                $placeholders
            );
        }

        if ($code === 'avr') {
            return $this->buildAvr(
                $source,
                $date,
                $number,
                $placeholders,
                $amounts
            );
        }

        if ($code === 'upd') {
            return $this->buildUpd(
                $source,
                $date,
                $number,
                $placeholders,
                $amounts,
                false
            );
        }

        return $this->buildUpd(
            $source,
            $date,
            $number,
            $placeholders,
            $amounts,
            true
        );
    }

    private function buildPzn(
        array $source,
        DateTimeImmutable $date,
        string $number,
        array $placeholders
    ): array {
        $application = $source['application'] ?? null;
        $estimate = $source['estimate'] ?? null;
        $parts = $source['parts'] ?? null;
        $works = $source['works'] ?? null;

        if (
            !is_array($application)
            || !is_array($estimate)
            || !is_array($parts)
            || !is_array($works)
        ) {
            throw new RuntimeException(
                'Не подготовлены данные для ПЗН.'
            );
        }

        if (trim($number) === '') {
            throw new RuntimeException(
                'Не подготовлен номер ПЗН.'
            );
        }

        $isCasco = in_array(
            $application['ub_type'] ?? null,
            [1, '1', true],
            true
        );

        /*
         * Используем суммы строк, а не цену за единицу.
         * Дополнительно на количество их не умножаем.
         *
         * ОСАГО: сумма ПЗН.
         * КАСКО: сумма со скидкой.
         */
        $partAmountField = $isCasco
            ? 'price_ic_half'
            : 'price_pzn';

        /*
         * База сравнения для выделения строки:
         * ОСАГО — сумма СК;
         * КАСКО — сумма СК со скидкой.
         */
        $partInsuranceField = $isCasco
            ? 'price_ic_half'
            : 'price_ic';

        $partsRows = [];
        $worksRows = [];
        $boldRowTokens = [];

        $partsTotal = 0;
        $repairTotal = 0;
        $paintTotal = 0;

        /*
         * Запчасти.
         */
        foreach (array_values($parts) as $index => $part) {
            if (!is_array($part)) {
                throw new RuntimeException(
                    'Некорректная строка запчастей ПЗН: '
                    . ($index + 1)
                    . '.'
                );
            }

            $partId = $part['id'] ?? ($index + 1);

            $amount = $this->pznToCents(
                $part[$partAmountField] ?? 0,
                "spare_parts#{$partId}.{$partAmountField}"
            );

            $insuranceAmount = $this->pznToCents(
                $part[$partInsuranceField] ?? 0,
                "spare_parts#{$partId}.{$partInsuranceField}"
            );

            $partsTotal = $this->pznAdd(
                $partsTotal,
                $amount
            );

            $name = $this->pznText(
                $part['name'] ?? null,
                'Запасная часть'
            );

            /*
             * Метка будет удалена обработчиком DOCX,
             * который выделит всю строку жирным.
             */
            if ($amount !== $insuranceAmount) {
                $token = 'MANDARINBOLD'
                    . bin2hex(random_bytes(16))
                    . 'END';

                $name .= $token;
                $boldRowTokens[] = $token;
            }

            $partsRows[] = [
                'SparePart' => $name,

                'summ' => $this->pznFormatMoney(
                    $amount
                ),

                'part_number' => $this->pznText(
                    $part['part_number'] ?? null,
                    '—'
                ),
            ];
        }

        /*
         * Ремонтные и окрасочные работы.
         * Сохраняем порядок из source.
         */
        foreach (array_values($works) as $index => $work) {
            if (!is_array($work)) {
                throw new RuntimeException(
                    'Некорректная строка работ ПЗН: '
                    . ($index + 1)
                    . '.'
                );
            }

            $workId = $work['id'] ?? ($index + 1);

            $amount = $this->pznToCents(
                $work['sum_pzn'] ?? 0,
                "works#{$workId}.sum_pzn"
            );

            $insuranceAmount = $this->pznToCents(
                $work['sum_sk'] ?? 0,
                "works#{$workId}.sum_sk"
            );

            $rate = $this->pznToCents(
                $work['price'] ?? 0,
                "works#{$workId}.price"
            );

            /*
             * Здесь pznToCents используется как преобразование
             * десятичного значения в сотые доли часа.
             */
            $hours = $this->pznToCents(
                $work['hours_pzn']
                ?? $work['pzn_hours']
                ?? $work['count_hours']
                ?? 0,
                "works#{$workId}.hours_pzn"
            );

            if ($this->pznIsPaint($work)) {
                $paintTotal = $this->pznAdd(
                    $paintTotal,
                    $amount
                );
            } else {
                $repairTotal = $this->pznAdd(
                    $repairTotal,
                    $amount
                );
            }

            $name = $this->pznText(
                $work['name'] ?? null,
                'Ремонтные работы'
            );

            if ($amount !== $insuranceAmount) {
                $token = 'MANDARINBOLD'
                    . bin2hex(random_bytes(16))
                    . 'END';

                $name .= $token;
                $boldRowTokens[] = $token;
            }

            $worksRows[] = [
                'work_name' => $name,

                'price_w' => $rate > 0
                    ? $this->pznFormatMoney($rate)
                    : '—',

                'count_hours' => $hours > 0
                    ? $this->pznFormatHours($hours)
                    : '—',

                'sum_w' => $this->pznFormatMoney(
                    $amount
                ),
            ];
        }

        /*
         * Плановые расходные материалы из сметы.
         */
        $materialsTotal = $this->pznToCents(
            $estimate['paint_materials_plan'] ?? 0,
            'estimates.paint_materials_plan'
        );

        $worksTotal = $this->pznAdd(
            $repairTotal,
            $paintTotal
        );

        $plannedTotal = $this->pznAdd(
            $partsTotal,
            $worksTotal
        );

        $plannedTotal = $this->pznAdd(
            $plannedTotal,
            $materialsTotal
        );

        /*
         * НДС рассчитывается от итога ПЗН.
         * Согласованные суммы ремонта здесь не используются.
         */
        $vat = $this->calculatePznVat(
            $source,
            $plannedTotal
        );

        $pznPlaceholders = array_merge(
            $placeholders,
            [
                'number' => $number,

                /*
                 * Совместимость с текущим шаблоном ПЗН,
                 * в котором присутствует ${sch_number}.
                 */
                'sch_number' => $number,

                'Date' => $date->format('d.m.Y'),

                'price_sp_full' => $this->pznFormatMoney(
                    $partsTotal
                ),

                /*
                 * Общая стоимость работ:
                 * ремонтные + окрасочные.
                 */
                'price_repair' => $this->pznFormatMoney(
                    $worksTotal
                ),

                /*
                 * Отдельные итоги для шаблонов,
                 * где ремонт и окраска разделены.
                 */
                'price_repair_only' => $this->pznFormatMoney(
                    $repairTotal
                ),

                'price_paint' => $this->pznFormatMoney(
                    $paintTotal
                ),

                'price_zip' => $this->pznFormatMoney(
                    $materialsTotal
                ),

                'price_repair_full' => $this->pznFormatMoney(
                    $vat['net']
                ),

                'amount_net' => $this->pznFormatMoney(
                    $vat['net']
                ),

                'nds_label' => $vat['label'],

                'nds' => $this->pznFormatMoney(
                    $vat['vat']
                ),

                'summ_nds' => $this->pznFormatMoney(
                    $vat['gross']
                ),

                'summ_str' => $this->amountWords->format(
                    $vat['gross']
                ),
            ]
        );

        return [
            'document_date' => $date->format('Y-m-d'),

            'placeholders' => $pznPlaceholders,

            'rows' => [
                [
                    'anchor' => 'SparePart',
                    'rows' => $partsRows,
                ],
                [
                    'anchor' => 'work_name',
                    'rows' => $worksRows,
                ],
            ],

            'bold_row_tokens' => $boldRowTokens,

            'details' => [
                'money_unit' => 'kopeck',

                'loss_type' => $isCasco
                    ? 'casco'
                    : 'osago',

                'totals' => [
                    'parts' => $partsTotal,
                    'repair' => $repairTotal,
                    'paint' => $paintTotal,
                    'works' => $worksTotal,
                    'materials' => $materialsTotal,
                    'planned_total' => $plannedTotal,
                    'net' => $vat['net'],
                    'vat' => $vat['vat'],
                    'gross' => $vat['gross'],
                ],

                'sources' => [
                    'parts' => 'spare_parts.' . $partAmountField,
                    'parts_comparison' =>
                        'spare_parts.' . $partInsuranceField,
                    'works' => 'works.sum_pzn',
                    'works_comparison' => 'works.sum_sk',
                    'materials' => 'estimates.paint_materials_plan',
                ],

                'bold_rows_count' => count($boldRowTokens),

                'warnings' => [],
            ],
        ];
    }

    private function buildAvr(
        array $source,
        DateTimeImmutable $date,
        string $number,
        array $placeholders,
        array $amounts
    ): array {
        /*
         * В AVR нет отдельных полей НДС.
         * Поэтому цена услуги и сумма прописью —
         * итог с НДС.
         */
        $gross = $this->amountInt(
            $amounts,
            'gross'
        );

        return [
            'document_date' => $date->format('Y-m-d'),

            'placeholders' => array_merge(
                $placeholders,
                [
                    'number' => $number,
                    'Date' => $date->format('d.m.Y'),

                    'price_repair_full' => $this->formatMoney(
                        $gross
                    ),

                    'summ_str' => $this->amountWords->format(
                        $gross
                    ),
                ]
            ),

            'rows' => [],
            'details' => [
                'money_unit' => 'kopeck',
                'amounts' => $amounts,
            ],
        ];
    }

    private function buildUpd(
        array $source,
        DateTimeImmutable $date,
        string $number,
        array $placeholders,
        array $amounts,
        bool $defect
    ): array {
        /*
         * В УПД:
         *
         * price_repair_full — сумма без НДС;
         * nds               — НДС;
         * summ_nds          — сумма с НДС.
         */
        $net = $this->amountInt(
            $amounts,
            'net'
        );

        $nds = $this->amountInt(
            $amounts,
            'vat'
        );

        $gross = $this->amountInt(
            $amounts,
            'gross'
        );

        $updPlaceholders = array_merge(
            $placeholders,
            [
                'number' => $number,
                'Date' => $date->format('d.m.Y'),

                'price_repair_full' => $this->formatMoney(
                    $net
                ),

                'nds' => $this->formatMoney(
                    $nds
                ),

                'summ_nds' => $this->formatMoney(
                    $gross
                ),
            ]
        );

        if ($defect) {
            /*
             * В шаблоне upd_def используется номер
             * убытка, а не номер основного счёта.
             */
            $updPlaceholders['ub_number'] =
                $this->value(
                    $source['application'] ?? [],
                    [
                        'numberInsuranceCompanyApplication',
                        'ub_number',
                    ]
                );
        }

        return [
            'document_date' => $date->format('Y-m-d'),

            'placeholders' => $updPlaceholders,

            'rows' => [],

            'details' => [
                'money_unit' => 'kopeck',
                'amounts' => $amounts,
                'document_kind' => $defect
                    ? 'defect'
                    : 'repair',
            ],
        ];
    }

    private function commonPlaceholders(
        array $source,
        DateTimeImmutable $date,
        string $number
    ): array {
        $application = $source['application'] ?? [];
        $insurance = $source['insurance'] ?? [];
        $legal = $source['legal_entity'] ?? [];

        if (
            !is_array($application)
            || !is_array($insurance)
            || !is_array($legal)
        ) {
            throw new RuntimeException(
                'Не подготовлены исходные данные финансовой формы.'
            );
        }

        $requisites = $this->requisitesBuilder->build(
            $source
        );

        $entityType = $this->value(
            $legal,
            ['entity_type']
        );

        $isIp = in_array(
            $entityType,
            ['ip', 'individual_entrepreneur'],
            true
        );

        $insuranceBasis = $this->insuranceBasis(
            $application,
            $insurance
        );

        return array_merge(
            $requisites,
            [
                'number' => $number,
                'Date' => $date->format('d.m.Y'),

                'CarModel' => $this->value(
                    $application,
                    ['CarModel', 'car_model']
                ),

                'Client' => $this->value(
                    $application,
                    [
                        'ClientName',
                        'client_name',
                        'client_full_name',
                    ]
                ),

                'gnz' => $this->value(
                    $application,
                    ['gnz', 'plate_number']
                ),

                'vin' => $this->value(
                    $application,
                    ['vin', 'VIN']
                ),

                'mnf_date' => $this->value(
                    $application,
                    [
                        'mnf_year',
                        'manufacture_year',
                        'car_year',
                    ]
                ),

                'ub_number' => $this->value(
                    $application,
                    [
                        'numberInsuranceCompanyApplication',
                        'ub_number',
                    ]
                ),

                'id_insuranceCompany' => $this->value(
                    $application,
                    [
                        'numberInsuranceCompanyApplication',
                        'id_insuranceCompany',
                    ]
                ),

                'ic_fullname' => $this->value(
                    $insurance,
                    ['full_name', 'ic_fullname', 'name']
                ),

                'ic_address' => $this->value(
                    $insurance,
                    ['address', 'ic_address']
                ),

                'ic_inn' => $this->value(
                    $insurance,
                    ['inn', 'ic_inn']
                ),

                'ic_kpp' => $this->value(
                    $insurance,
                    ['kpp', 'ic_kpp']
                ),

                'name' => $this->value(
                    $legal,
                    ['short_name', 'name', 'full_name']
                ),

                'Director' => $this->value(
                    $legal,
                    [
                        'director_name',
                        'signatory_name',
                        'full_name',
                    ]
                ),

                'Buh' => $this->value(
                    $legal,
                    [
                        'chief_accountant_name',
                        'accountant_name',
                        'buh_name',
                    ]
                ),

                'Ip_name' => $isIp
                    ? $this->value(
                        $legal,
                        [
                            'full_name',
                            'director_name',
                        ]
                    )
                    : '',

                'ogrnip' => $isIp
                    ? $this->value(
                        $legal,
                        ['ogrnip', 'ogrn']
                    )
                    : '',

                'osn' => $insuranceBasis,
            ]
        );
    }

    private function insuranceBasis(
        array $application,
        array $insurance
    ): string {
        $isCasco = in_array(
            $application['ub_type'] ?? null,
            [1, '1', true],
            true
        );

        $keys = $isCasco
            ? ['osn_casco', 'basis_casco', 'basis', 'osn']
            : ['osn_osago', 'basis_osago', 'basis', 'osn'];

        return $this->value($insurance, $keys);
    }

    private function documentNumber(
        array $source,
        string $key
    ): string {
        $number = $source['numbers'][$key] ?? null;

        if (
            !is_string($number)
            && !is_int($number)
        ) {
            throw new RuntimeException(
                "Не подготовлен номер документа: {$key}."
            );
        }

        $number = trim((string) $number);

        if ($number === '') {
            throw new RuntimeException(
                "Не подготовлен номер документа: {$key}."
            );
        }

        return $number;
    }

    private function amountInt(
        array $amounts,
        string $key
    ): int {
        $value = $amounts[$key] ?? null;

        if (!is_int($value)) {
            throw new RuntimeException(
                "В расчёте отсутствует сумма {$key}."
            );
        }

        if ($value < 0) {
            throw new RuntimeException(
                "Сумма {$key} не может быть отрицательной."
            );
        }

        return $value;
    }

    private function formatMoney(int $kopecks): string
    {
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

    private function value(
        array $data,
        array $keys
    ): string {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;

            if (
                is_string($value)
                || is_int($value)
                || is_float($value)
            ) {
                $value = trim((string) $value);

                if ($value !== '') {
                    return $value;
                }
            }
        }

        return '';
    }

    private function calculatePznVat(
        array $source,
        int $plannedTotal
    ): array {
        $finance = $source['finance'] ?? [];

        $planned = is_array($finance['planned'] ?? null)
            ? $finance['planned']
            : [];

        $approved = is_array($finance['approved'] ?? null)
            ? $finance['approved']
            : [];

        /*
         * Для ПЗН приоритет имеет режим планового расчёта.
         * Если его нет, используем настройки согласованного расчёта.
         */
        $mode = $planned['vat_mode']
            ?? $approved['vat_mode']
            ?? 'added';

        $rate = $planned['vat_rate']
            ?? $approved['vat_rate']
            ?? 0;

        $rate = (int) $rate;

        $withoutVat = (bool) (
            $planned['without_vat']
            ?? $approved['without_vat']
            ?? false
        );

        if ($withoutVat || $rate === 0) {
            return [
                'net' => $plannedTotal,
                'vat' => 0,
                'gross' => $plannedTotal,
                'label' => 'Без НДС',
            ];
        }

        if (!in_array($mode, ['added', 'included'], true)) {
            throw new RuntimeException(
                "Неизвестный режим НДС для ПЗН: {$mode}."
            );
        }

        if ($mode === 'added') {
            $net = $plannedTotal;

            /*
             * rate = 500 означает 5%.
             * 10000 = 100%.
             */
            $vat = $this->pznRoundedRatio(
                $net,
                $rate,
                10000
            );

            $gross = $this->pznAdd(
                $net,
                $vat
            );
        } else {
            /*
             * При включённом НДС исходная плановая сумма
             * считается суммой с НДС.
             */
            $gross = $plannedTotal;

            $vat = $this->pznRoundedRatio(
                $gross,
                $rate,
                10000 + $rate
            );

            $net = $gross - $vat;
        }

        return [
            'net' => $net,
            'vat' => $vat,
            'gross' => $gross,
            'label' => 'НДС ' . $this->pznFormatRate($rate) . '%',
        ];
    }

    private function pznIsPaint(array $work): bool
    {
        if (
            array_key_exists('is_paint', $work)
            && $work['is_paint'] !== null
        ) {
            return in_array(
                $work['is_paint'],
                [1, '1', true],
                true
            );
        }

        return ($work['work_category'] ?? '') === 'paint';
    }

    private function pznToCents(
        mixed $value,
        string $field
    ): int {
        if ($value === null || $value === '') {
            return 0;
        }

        if (!is_string($value) && !is_int($value)) {
            throw new RuntimeException(
                "Некорректное денежное значение {$field}."
            );
        }

        $value = str_replace(
            ',',
            '.',
            trim((string) $value)
        );

        if (
            preg_match(
                '/^([0-9]{1,12})(?:\.([0-9]{1,2}))?$/D',
                $value,
                $matches
            ) !== 1
        ) {
            throw new RuntimeException(
                "Некорректная денежная сумма {$field}."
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

    private function pznAdd(int $left, int $right): int
    {
        if ($right > PHP_INT_MAX - $left) {
            throw new RuntimeException(
                'Итоговая сумма ПЗН слишком велика.'
            );
        }

        return $left + $right;
    }

    private function pznRoundedRatio(
        int $amount,
        int $multiplier,
        int $divisor
    ): int {
        return intdiv(
            $amount * $multiplier
            + intdiv($divisor, 2),
            $divisor
        );
    }

    private function pznFormatMoney(int $kopecks): string
    {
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

    private function pznFormatHours(int $hundredths): string
    {
        return rtrim(
            rtrim(
                $this->pznFormatDecimal(
                    $hundredths,
                    100
                ),
                '0'
            ),
            ','
        );
    }

    private function pznFormatDecimal(
        int $value,
        int $factor
    ): string {
        return intdiv($value, $factor)
            . ','
            . str_pad(
                (string) ($value % $factor),
                strlen((string) ($factor - 1)),
                '0',
                STR_PAD_LEFT
            );
    }

    private function pznFormatRate(int $rate): string
    {
        $whole = intdiv($rate, 100);
        $fraction = $rate % 100;

        if ($fraction === 0) {
            return (string) $whole;
        }

        return rtrim(
            rtrim(
                $whole
                . '.'
                . str_pad(
                    (string) $fraction,
                    2,
                    '0',
                    STR_PAD_LEFT
                ),
                '0'
            ),
            '.'
        );
    }

    private function pznText(
        mixed $value,
        string $default
    ): string {
        $value = trim((string) ($value ?? ''));

        return $value === ''
            ? $default
            : $value;
    }
}