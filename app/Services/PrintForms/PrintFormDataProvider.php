<?php

namespace App\Services\PrintForms;

use App\Models\Application;
use App\Models\LegalEntity;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PrintFormDataProvider
{
    /**
     * Формирует единый плоский массив переменных для шаблона Word.
     */
    public function getPlaceholders(Application $app, ?LegalEntity $legalEntity = null, array $options = []): array
    {
        $app->loadMissing([
            'insuranceCompany',
            'ourCompany.legalEntity',
            'client',
            'car',
        ]);

        $legal = $legalEntity ?? $app->ourCompany?->legalEntity;
        $ic = $app->insuranceCompany;
        $docDate = !empty($options['doc_date']) ? Carbon::parse($options['doc_date']) : Carbon::now();
        $docNumber = $options['doc_number'] ?? ($app->claim_number ?? $app->id);

        $estimate = DB::table('estimates')->where('application_id', $app->id)->first();

        // Расчет сумм с учетом НДС
        $ndsRate = (float) ($legal?->nds_rate ?? 0);
        $totalAmount = (float) ($estimate->sum_sk ?? $estimate->price_repair_full ?? 0);

        $ndsAmount = 0.0;
        $amountWithoutNds = $totalAmount;

        if ($ndsRate > 0) {
            // Если включен режим "+ НДС"
            if ((int) ($app->nds_mode ?? 0) === 1) {
                $ndsAmount = round($totalAmount * ($ndsRate / 100), 2);
                $totalAmount = round($totalAmount + $ndsAmount, 2);
            } else {
                // Включая НДС
                $ndsAmount = round($totalAmount * $ndsRate / (100 + $ndsRate), 2);
                $amountWithoutNds = round($totalAmount - $ndsAmount, 2);
            }
        }

        return [
            // Документ
            'doc_number' => (string) $docNumber,
            'doc_date' => $docDate->format('d.m.Y'),
            'doc_date_text' => $this->formatDateRussian($docDate),
            'city_name' => $app->city_name ?? $legal?->city ?? 'г. Москва',

            // Дело
            'app_id' => (string) $app->id,
            'app_number' => (string) ($app->claim_number ?? $app->id),
            'claim_number' => (string) ($app->claim_number ?? ''),
            'insurance_case_number' => (string) ($app->un_number ?? $app->claim_number ?? ''),

            // Заказчик / Клиент
            'client_full_name' => trim(($app->client_surname ?? '') . ' ' . ($app->client_name ?? '') . ' ' . ($app->client_patronymic ?? '')),
            'client_short_name' => $this->makeShortName($app->client_surname, $app->client_name, $app->client_patronymic),
            'client_phone' => (string) ($app->client_phone ?? ''),
            'client_email' => (string) ($app->client_email ?? ''),
            'client_passport' => trim(($app->client_passport_series ?? '') . ' ' . ($app->client_passport_number ?? '')),
            'client_passport_issued' => (string) ($app->client_passport_issued_by ?? ''),
            'client_passport_date' => !empty($app->client_passport_date) ? Carbon::parse($app->client_passport_date)->format('d.m.Y') : '',

            // Автомобиль
            'car_brand_model' => trim(($app->car_mark ?? '') . ' ' . ($app->car_model ?? '')),
            'car_vin' => (string) ($app->car_vin ?? $app->vin ?? ''),
            'car_plate' => (string) ($app->car_gnz ?? $app->gnz ?? ''),
            'car_year' => (string) ($app->car_year ?? ''),
            'car_color' => (string) ($app->car_color ?? ''),
            'car_pts_sts' => (string) ($app->car_sts ?? $app->car_pts ?? ''),

            // Страховая компания
            'ic_name' => (string) ($ic->name ?? ''),
            'ic_full_name' => (string) ($ic->full_name ?? $ic->name ?? ''),
            'ic_inn' => (string) ($ic->inn ?? ''),
            'ic_kpp' => (string) ($ic->kpp ?? ''),
            'ic_address' => (string) ($ic->legal_address ?? $ic->address ?? ''),

            // Наше Юридическое лицо (Исполнитель / Поставщик)
            'company_name' => (string) ($legal?->name ?? ''),
            'company_full_name' => (string) ($legal?->full_name ?? $legal?->name ?? ''),
            'company_inn' => (string) ($legal?->inn ?? ''),
            'company_kpp' => (string) ($legal?->kpp ?? ''),
            'company_ogrn' => (string) ($legal?->ogrn ?? ''),
            'company_address' => (string) ($legal?->legal_address ?? $legal?->address ?? ''),
            'company_bank_name' => (string) ($legal?->bank_name ?? ''),
            'company_bik' => (string) ($legal?->bik ?? ''),
            'company_rs' => (string) ($legal?->rs ?? ''),
            'company_ks' => (string) ($legal?->ks ?? ''),
            'director_post' => (string) ($legal?->director_post ?? 'Генеральный директор'),
            'director_name' => (string) ($legal?->director_name ?? ''),
            'director_name_short' => (string) ($legal?->director_name_short ?? $legal?->director_name ?? ''),
            'director_name_genitive' => (string) ($legal?->director_name_genitive ?? $legal?->director_name ?? ''),

            // Финансовые показатели
            'total_amount' => number_format($totalAmount, 2, '.', ' '),
            'total_amount_words' => $this->rublesToWords($totalAmount),
            'amount_without_nds' => number_format($amountWithoutNds, 2, '.', ' '),
            'nds_rate' => (string) $ndsRate,
            'nds_amount' => number_format($ndsAmount, 2, '.', ' '),
            'nds_amount_words' => $ndsAmount > 0 ? $this->rublesToWords($ndsAmount) : 'Без НДС',
        ];
    }

    /**
     * Детализация запчастей для табличных блоков Word (cloneRow).
     */
    public function getPartsTableData(int $applicationId): array
    {
        $parts = DB::table('spare_parts')
            ->where('application_id', $applicationId)
            ->where('is_deleted', false)
            ->get();

        $rows = [];
        $i = 1;
        foreach ($parts as $p) {
            $qty = (int) ($p->count ?? 1);
            $price = (float) ($p->price_sk ?? $p->price_pzn ?? 0);
            $sum = $price * $qty;

            $rows[] = [
                'n' => (string) $i++,
                'part_name' => (string) ($p->name ?? 'Запасная часть'),
                'part_code' => (string) ($p->code ?? $p->catalog_number ?? ''),
                'part_qty' => (string) $qty,
                'part_price' => number_format($price, 2, '.', ' '),
                'part_sum' => number_format($sum, 2, '.', ' '),
            ];
        }

        return $rows;
    }

    /**
     * Детализация работ для табличных блоков Word (cloneRow).
     */
    public function getWorksTableData(int $applicationId): array
    {
        $works = DB::table('works')
            ->where('application_id', $applicationId)
            ->get();

        $rows = [];
        $i = 1;
        foreach ($works as $w) {
            $hours = (float) ($w->hours_pzn ?? $w->hours ?? 1);
            $rate = (float) ($w->price ?? $w->price_per_hour ?? 0);
            $sum = (float) ($w->sum_sk ?? ($hours * $rate));

            $rows[] = [
                'n' => (string) $i++,
                'work_name' => (string) ($w->name ?? 'Ремонтные работы'),
                'work_code' => (string) ($w->code ?? ''),
                'work_hours' => number_format($hours, 2, '.', ' '),
                'work_rate' => number_format($rate, 2, '.', ' '),
                'work_sum' => number_format($sum, 2, '.', ' '),
            ];
        }

        return $rows;
    }

    protected function makeShortName(?string $surname, ?string $name, ?string $patronymic): string
    {
        $res = trim((string) $surname);
        if (!empty($name)) {
            $res .= ' ' . mb_substr(trim($name), 0, 1) . '.';
        }
        if (!empty($patronymic)) {
            $res .= ' ' . mb_substr(trim($patronymic), 0, 1) . '.';
        }
        return $res;
    }

    protected function formatDateRussian(Carbon $date): string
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
            12 => 'декабря'
        ];
        return '«' . $date->format('d') . '» ' . ($months[$date->month] ?? '') . ' ' . $date->year . ' г.';
    }

    protected function rublesToWords(float $amount): string
    {
        // Стандартное представление суммы прописью (рубли, копейки)
        $rub = floor($amount);
        $kop = round(($amount - $rub) * 100);
        return sprintf('%s руб. %02d коп.', number_format($rub, 0, '', ' '), $kop);
    }
}