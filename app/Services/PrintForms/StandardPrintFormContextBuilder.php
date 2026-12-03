<?php

namespace App\Services\PrintForms;

use DateTimeImmutable;
use RuntimeException;

class StandardPrintFormContextBuilder
{
    /**
     * Поля, в которых может храниться выбранный вариант МРК
     * для запчасти.
     */


    /**
     * Плановая цена/стоимость выбранной запчасти.
     * Используется как резервный признак выбора МРК,
     * если отдельного поля варианта в строке нет.
     */


    /**
     * Поля-флаги плановой работы.
     */


    public function __construct(
        private InvoiceRequisitesBuilder $requisitesBuilder
    ) {
    }

    public function build(
        array $source,
        string $code,
        ?string $documentDate = null
    ): array {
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
                'Некорректная дата печатной формы.'
            );
        }

        $application = $source['application'] ?? [];
        $insurance = $source['insurance'] ?? [];
        $legal = $source['legal_entity'] ?? [];
        $mrk = $source['mrk'] ?? [];

        if (
            !is_array($application)
            || !is_array($insurance)
            || !is_array($legal)
            || !is_array($mrk)
        ) {
            throw new RuntimeException(
                'Некорректный источник стандартной печатной формы.'
            );
        }

        $placeholders = $this->requisitesBuilder->build(
            $source
        );

        $placeholders = array_merge(
            $placeholders,
            [
                'CarModel' => $this->first(
                    $application,
                    ['CarModel', 'car_model']
                ),

                'Client' => $this->first(
                    $application,
                    [
                        'ClientName',
                        'client_name',
                        'client_full_name',
                    ]
                ),

                'Date' => $this->formatDate($date),

                'city' => $this->text(
                    $application,
                    'city'
                ),

                'gnz' => $this->text(
                    $application,
                    'gnz'
                ),

                'vin' => $this->text(
                    $application,
                    'vin'
                ),

                /*
                 * in_face относится к юрлицу исполнителя,
                 * а не к заявке.
                 */
                'in_face' => $this->text(
                    $legal,
                    'in_face'
                ),

                'name' => $this->text(
                    $application,
                    'name'
                ),

                'phone' => $this->first(
                    $application,
                    [
                        'ClientPhone',
                        'client_phone',
                        'phone',
                    ]
                ),

                'email' => $this->first(
                    $legal,
                    [
                        'email',
                        'company_email',
                    ]
                ),

                'ic_email' => $this->first(
                    $insurance,
                    [
                        'email',
                        'ic_email',
                    ]
                ),

                'service_description' => $this->first(
                    $application,
                    [
                        'service_description',
                        'service_name',
                    ]
                ),

                'DTPdate' => $this->formatApplicationDate(
                    $application,
                    'DTPdate'
                ),

                'start_date' => $this->formatApplicationDate(
                    $application,
                    'start_date'
                ),

                'end_date' => $this->formatApplicationDate(
                    $application,
                    'end_date'
                ),

                'wait_sp' => $this->text(
                    $application,
                    'wait_sp'
                ),

                'birthday' => $this->formatApplicationDate(
                    $application,
                    'birthday'
                ),

                'pass_ser' => $this->first(
                    $application,
                    [
                        'ClientPasport',
                        'client_passport_series',
                    ]
                ),

                'pass_num' => $this->first(
                    $application,
                    [
                        'ClientPasport_number',
                        'client_passport_number',
                    ]
                ),

                'pass_date' => $this->formatApplicationDate(
                    $application,
                    'ClientPasport_date'
                ),

                'pass_struct' => $this->first(
                    $application,
                    [
                        'ClientPasport_struct',
                        'client_passport_issued_by',
                    ]
                ),

                'ub_type' => $this->text(
                    $application,
                    'ub_type'
                ),

                'number' => $this->text(
                    $application,
                    'id'
                ),

                'id_insuranceCompany' => $this->first(
                    $application,
                    [
                        'numberInsuranceCompanyApplication',
                        'id_insuranceCompany',
                    ]
                ),

                'ub_number' => $this->first(
                    $application,
                    [
                        'numberInsuranceCompanyApplication',
                        'ub_number',
                    ]
                ),

                'mrk' => $this->text(
                    $mrk,
                    'short_name'
                ),

                'mrk_full' => $this->text(
                    $mrk,
                    'name'
                ),

                'mrk_phone' => $this->text(
                    $mrk,
                    'phone'
                ),
            ]
        );
        /*
         * Отсутствующие паспортные данные оставляем
         * в виде строк для заполнения от руки.
         * В БД эти значения не записываются.
         */
        $passportDefaults = [
            'pass_ser' => '________',
            'pass_num' => '____________',
            'pass_date' => '___ ______________ 20___ г.',
            'pass_struct' => '________________________________________',
        ];

        foreach ($passportDefaults as $marker => $default) {
            $value = $placeholders[$marker] ?? null;

            if (
                $value === null
                || (is_string($value) && trim($value) === '')
            ) {
                $placeholders[$marker] = $default;
            }
        }

        return [
            'code' => $code,
            'document_date' => $documentDate,

            'placeholders' => $this->withoutNulls(
                $placeholders
            ),

            'rows' => $this->rows(
                $source,
                $code
            ),
        ];
    }

    private function rows(
        array $source,
        string $code
    ): array {
        return match ($code) {
            'ds',
            'rv' => [
                    [
                        'anchor' => 'id_sp',
                        'rows' => $this->partRows($source),
                    ],
                    [
                        'anchor' => 'num',
                        'rows' => $this->plannedWorkRows($source),
                    ],
                ],

            'hda' => [
                [
                    'anchor' => 'id_row',
                    'rows' => $this->hdaRows($source),
                ],
            ],

            default => [],
        };
    }

    /**
     * Запчасти для DS и RV.
     *
     * Включаются только строки, где определён любой
     * вариант МРК:
     *
     * Б/У;
     * оригинал;
     * аналог;
     * СТО.
     */
    private function partRows(array $source): array
    {
        $parts = $source['parts'] ?? [];

        if (!is_array($parts)) {
            throw new RuntimeException(
                'Раздел parts должен быть массивом.'
            );
        }

        $rows = [];

        foreach (array_values($parts) as $part) {
            if (!is_array($part)) {
                continue;
            }

            /*
             * Единственное условие попадания запчасти
             * в DS/RV — заполненное selected_mrk.
             *
             * Значения 0 и "0" считаются незаполненными.
             */
            $selectedMrk = $part['selected_mrk'] ?? null;

            if (
                $selectedMrk === null
                || trim((string) $selectedMrk) === ''
                || trim((string) $selectedMrk) === '0'
            ) {
                continue;
            }

            $rows[] = [
                'id_sp' => (string) (count($rows) + 1),

                'SparePart' => $this->first(
                    $part,
                    [
                        'name',
                        'PartName',
                        'part_name',
                        'title',
                    ]
                ),
            ];
        }

        return $rows;
    }

    /**
     * Плановые работы для DS и RV.
     *
     * В строку передаётся только название работы.
     * Количество, цена, часы и сумма намеренно
     * не передаются.
     */
    private function plannedWorkRows(array $source): array
    {
        $works = $source['planned_works'] ?? [];

        if (!is_array($works)) {
            throw new RuntimeException(
                'Раздел planned_works должен быть массивом.'
            );
        }

        $rows = [];

        foreach (array_values($works) as $work) {
            if (!is_array($work)) {
                continue;
            }

            /*
             * Дополнительную проверку оставляем
             * для защиты от некорректного контекста.
             */
            if (
                ($work['approval_status'] ?? null)
                !== 'approved'
            ) {
                continue;
            }

            $name = $this->first(
                $work,
                [
                    'name',
                    'Work',
                    'work_name',
                    'title',
                ]
            );

            if ($name === '') {
                continue;
            }

            $rows[] = [
                'num' => (string) (count($rows) + 1),
                'Work' => $name,
            ];
        }

        return $rows;
    }

    /**
     * Строки для HDA.
     */
    private function hdaRows(array $source): array
    {
        $troubleshooting = $source['troubleshooting'] ?? [];

        if (!is_array($troubleshooting)) {
            throw new RuntimeException(
                'Раздел troubleshooting должен быть массивом.'
            );
        }

        $rows = [];

        foreach (
            array_values($troubleshooting)
            as $row
        ) {
            if (!is_array($row)) {
                continue;
            }

            $rows[] = [
                'id_row' => (string) (count($rows) + 1),

                'PartName' => $this->text(
                    $row,
                    'PartName'
                ),

                'Work' => $this->text(
                    $row,
                    'Work'
                ),
            ];
        }

        return $rows;
    }



    private function formatApplicationDate(
        array $application,
        string $key
    ): string {
        $value = $application[$key] ?? null;

        if (!$value) {
            return '';
        }

        try {
            $date = new DateTimeImmutable(
                (string) $value
            );

            return $this->formatDate($date);
        } catch (\Throwable) {
            return '';
        }
    }

    private function formatDate(
        DateTimeImmutable $date
    ): string {
        $months = [
            1 => 'января',
            2 => 'февраля',
            3 => 'марта',
            4 => 'апреля',
            5 => 'мая',
            6 => 'июня',
            7 => 'июля',
            8 => 'августа',
            9 => 'сентября',
            10 => 'октября',
            11 => 'ноября',
            12 => 'декабря',
        ];

        return $date->format('j')
            . ' '
            . $months[(int) $date->format('n')]
            . ' '
            . $date->format('Y')
            . ' г.';
    }

    private function first(
        array $data,
        array $keys
    ): string {
        foreach ($keys as $key) {
            $value = $this->text(
                $data,
                $key
            );

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function text(
        array $data,
        string $key
    ): string {
        $value = $data[$key] ?? '';

        return is_scalar($value)
            ? trim((string) $value)
            : '';
    }

    private function withoutNulls(
        array $values
    ): array {
        return array_filter(
            $values,
            static fn($value): bool =>
                $value !== null
        );
    }
}