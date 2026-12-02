<?php

namespace App\Services\PrintForms;

use App\Models\Application;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PrintFormManager
{
    public function __construct(
        protected PrintFormDataProvider $dataProvider,
        protected DocxPrintGenerator $generator
    ) {
    }

    /**
     * Получить список доступных форм для дела (по его СК).
     */
    public function getAvailableFormsForApplication(Application $app): array
    {
        $insuranceCompanyId = $app->insurance_company_id ?? $app->id_ic;

        return DB::table('print_form_types as pft')
            ->join('insurance_company_print_forms as icpf', 'icpf.print_form_type_id', '=', 'pft.id')
            ->where('icpf.insurance_company_id', $insuranceCompanyId)
            ->where('pft.is_active', true)
            ->select([
                'pft.id',
                'pft.code',
                DB::raw('COALESCE(icpf.custom_title, pft.name) as title'),
                'pft.category',
                'pft.supports_facsimile',
                'icpf.default_facsimile',
            ])
            ->orderBy('icpf.sort_order')
            ->get()
            ->toArray();
    }

    /**
     * Сгенерировать готовый документ по коду формы.
     */
    public function buildDocument(
        Application $app,
        string $formCode,
        bool $useFacsimile = false,
        ?int $legalEntityId = null
    ): string {
        $insuranceCompanyId = $app->insurance_company_id ?? $app->id_ic;

        // 1. Проверяем доступность формы для СК
        $formType = DB::table('print_form_types')
            ->where('code', $formCode)
            ->where('is_active', true)
            ->first();

        if (!$formType) {
            throw new RuntimeException("Печатная форма [{$formCode}] не найдена или отключена.");
        }

        // 2. Ищем шаблон: сначала под СК, затем базовый (insurance_company_id IS NULL)
        $template = DB::table('print_form_templates')
            ->where('print_form_type_id', $formType->id)
            ->where('is_active', true)
            ->where(function ($q) use ($insuranceCompanyId) {
                $q->where('insurance_company_id', $insuranceCompanyId)
                    ->orWhereNull('insurance_company_id');
            })
            ->orderByRaw('insurance_company_id IS NULL ASC') // сначала тот, где СК совпала точно
            ->first();

        if (!$template) {
            throw new RuntimeException("Не загружен docx-шаблон для формы {$formType->name}.");
        }

        // 3. Юридическое лицо
        $legalEntity = null;
        if ($legalEntityId) {
            $legalEntity = LegalEntity::find($legalEntityId);
        } else {
            $legalEntity = $app->ourCompany?->legalEntity;
        }

        // 4. Сбор переменных
        $placeholders = $this->dataProvider->getPlaceholders($app, $legalEntity);
        $parts = $formType->has_parts_table ? $this->dataProvider->getPartsTableData($app->id) : [];
        $works = $formType->has_works_table ? $this->dataProvider->getWorksTableData($app->id) : [];

        // 5. Генерация файла DOCX
        return $this->generator->generate(
            templateFilePath: storage_path('app/' . $template->file_path),
            placeholders: $placeholders,
            useFacsimile: $formType->supports_facsimile ? $useFacsimile : false,
            legalEntity: $legalEntity,
            partsRows: $parts,
            worksRows: $works
        );
    }
}