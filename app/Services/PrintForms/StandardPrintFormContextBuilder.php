<?php

namespace App\Services\PrintForms;

use DateTimeImmutable;
use RuntimeException;

class StandardPrintFormContextBuilder
{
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

        if (!$date || $date->format('Y-m-d') !== $documentDate) {
            throw new RuntimeException(
                'Некорректная дата печатной формы.'
            );
        }

        $application = $source['application'] ?? [];
        $insurance = $source['insurance'] ?? [];
        $legal = $source['legal_entity'] ?? [];
        $mrk = $source['mrk'] ?? [];

        $placeholders = $this->requisitesBuilder->build($source);

        $placeholders = array_merge(
            $placeholders,
            [
                'CarModel' => $this->first(
                    $application,
                    ['CarModel', 'car_model']
                ),

                'Client' => $this->first(
                    $application,
                    ['ClientName', 'client_name']
                ),

                'Date' => $this->formatDate($date),
                'city' => $this->text($application, 'city'),
                'gnz' => $this->text($application, 'gnz'),
                'vin' => $this->text($application, 'vin'),

                'in_face' => $this->text(
                    $legal,
                    'in_face'
                ),

                'name' => $this->text(
                    $application,
                    'name'
                ),

                'phone' => $this->text(
                    $application,
                    'ClientPhone'
                ),

                'email' => $this->text(
                    $application,
                    'our_email'
                ),

                'ic_email' => $this->text(
                    $insurance,
                    'email'
                ),

                'service_description' => $this->text(
                    $application,
                    'service_description'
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

                'pass_ser' => $this->text(
                    $application,
                    'ClientPasport'
                ),

                'pass_num' => $this->text(
                    $application,
                    'ClientPasport_number'
                ),

                'pass_date' => $this->formatApplicationDate(
                    $application,
                    'ClientPasport_date'
                ),

                'pass_struct' => $this->text(
                    $application,
                    'ClientPasport_struct'
                ),

                'ub_type' => $this->text(
                    $application,
                    'ub_type'
                ),

                'number' => $this->text(
                    $application,
                    'id'
                ),

                'id_insuranceCompany' => $this->text(
                    $application,
                    'numberInsuranceCompanyApplication'
                ),

                'ub_number' => $this->text(
                    $application,
                    'numberInsuranceCompanyApplication'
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

        return [
            'code' => $code,
            'document_date' => $documentDate,
            'placeholders' => $this->withoutNulls(
                $placeholders
            ),
            'rows' => $this->rows($source, $code),
        ];
    }

    private function rows(
        array $source,
        string $code
    ): array {
        if ($code === 'ds') {
            return [
                [
                    'anchor' => 'id_sp',
                    'rows' => array_map(
                        fn(array $row, int $index): array => [
                            'id_sp' => (string) ($index + 1),
                            'SparePart' => $this->text(
                                $row,
                                'name'
                            ),
                        ],
                        $source['parts'] ?? [],
                        array_keys($source['parts'] ?? [])
                    ),
                ],
                [
                    'anchor' => 'num',
                    'rows' => array_map(
                        fn(array $row, int $index): array => [
                            'num' => (string) ($index + 1),
                            'Work' => $this->text(
                                $row,
                                'name'
                            ),
                        ],
                        $source['works'] ?? [],
                        array_keys($source['works'] ?? [])
                    ),
                ],
            ];
        }

        if ($code === 'hda') {
            return [
                [
                    'anchor' => 'id_row',
                    'rows' => array_map(
                        fn(array $row, int $index): array => [
                            'id_row' => (string) ($index + 1),
                            'PartName' => $row['PartName'] ?? '',
                            'Work' => $row['Work'] ?? '',
                        ],
                        $source['troubleshooting'] ?? [],
                        array_keys($source['troubleshooting'] ?? [])
                    ),
                ],
            ];
        }

        if ($code === 'rv') {
            return [
                [
                    'anchor' => 'id_sp',
                    'rows' => array_map(
                        fn(array $row, int $index): array => [
                            'id_sp' => (string) ($index + 1),
                            'SparePart' => $this->text(
                                $row,
                                'name'
                            ),
                        ],
                        $source['parts'] ?? [],
                        array_keys($source['parts'] ?? [])
                    ),
                ],
                [
                    'anchor' => 'num',
                    'rows' => array_map(
                        fn(array $row, int $index): array => [
                            'num' => (string) ($index + 1),
                            'Work' => $this->text(
                                $row,
                                'name'
                            ),
                        ],
                        $source['works'] ?? [],
                        array_keys($source['works'] ?? [])
                    ),
                ],
            ];
        }

        return [];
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
            $date = new DateTimeImmutable((string) $value);

            return $this->formatDate($date);
        } catch (\Throwable) {
            return '';
        }
    }

    private function formatDate(DateTimeImmutable $date): string
    {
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
            $value = $this->text($data, $key);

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

    private function withoutNulls(array $values): array
    {
        return array_filter(
            $values,
            static fn($value): bool => $value !== null
        );
    }
}