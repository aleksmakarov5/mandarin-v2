<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;
use Illuminate\Contracts\View\View;

class SparePartsReportExport implements
    FromView,
    ShouldAutoSize,
    WithTitle
{
    public function __construct(
        private readonly int $applicationId
    ) {
    }

    public function view(): View
    {
        $parts = DB::table('spare_parts')
            ->where('id_application', $this->applicationId)
            ->orderBy('id')
            ->get()
            ->filter(function (object $part): bool {
                $sto = $this->moneyToCents(
                    $part->price_sto ?? 0
                );

                $insurance = $this->moneyToCents(
                    $part->price_ic_full ?? 0
                );

                return $sto !== 0 && $sto !== $insurance;
            })
            ->values()
            ->map(function (object $part): array {
                $selectedMrk = (string) (
                    $part->selected_mrk ?? ''
                );

                [$selectedPrice, $selectedType, $color] = match (
                $selectedMrk
                ) {
                    '2' => [
                        $part->price_analogue ?? 0,
                        'Аналог',
                        '#5b9bd5',
                    ],

                    '3' => [
                        $part->price_used ?? 0,
                        'Б/У',
                        '#c9a0dc',
                    ],

                    default => [
                        $part->price_original ?? 0,
                        'Новый оригинал',
                        '#70ad47',
                    ],
                };

                return [
                    'part_number' => (string) (
                        $part->part_number ?? ''
                    ),

                    'name' => (string) (
                        $part->name ?? ''
                    ),

                    'price_ic_full' => $this->excelNumber(
                        $part->price_ic_full ?? 0
                    ),

                    /*
                     * В старом отчёте среднерыночная
                     * стоимость автоматически равнялась нулю.
                     */
                    'price_market' => 0,

                    'price_original' => $this->excelNumber(
                        $part->price_original ?? 0
                    ),

                    'price_selected' => $this->excelNumber(
                        $selectedPrice
                    ),

                    'selected_type' => $selectedType,
                    'selected_color' => $color,
                ];
            });

        return view(
            'exports.spare-parts-report',
            [
                'parts' => $parts,
                'applicationId' => $this->applicationId,
            ]
        );
    }

    public function title(): string
    {
        return 'Запчасти';
    }

    private function moneyToCents(mixed $value): int
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '') {
            return 0;
        }

        $value = str_replace(
            [' ', ','],
            ['', '.'],
            $value
        );

        if (
            !preg_match(
                '/^\d+(?:\.\d{1,2})?$/D',
                $value
            )
        ) {
            return 0;
        }

        [$whole, $fraction] = array_pad(
            explode('.', $value, 2),
            2,
            ''
        );

        return ((int) $whole * 100)
            + (int) str_pad(
                $fraction,
                2,
                '0',
                STR_PAD_RIGHT
            );
    }

    private function excelNumber(mixed $value): string
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '') {
            return '0';
        }

        $value = str_replace(
            [' ', ','],
            ['', '.'],
            $value
        );

        return is_numeric($value)
            ? $value
            : '0';
    }
}