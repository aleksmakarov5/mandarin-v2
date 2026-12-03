<?php

namespace App\Services\PrintForms;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PrintFormCapabilityService
{
    /*
     * На этом этапе реально готов только комплект счёта.
     * Остальные формы появятся в интерфейсе после подключения
     * общего контекстного обработчика.
     */
    private const HANDLERS = [
        'sch' => 'invoice_bundle',

        'dk' => 'standard',
        'if' => 'standard',
        'sogl' => 'standard',

        'ap' => 'standard',
        'ap_osmotr' => 'standard',
        'as' => 'standard',

        'ds' => 'standard_rows',
        'hda' => 'standard_rows',
        'rv' => 'standard_rows',

        'pzn' => 'financial',
        'avr' => 'financial',
        'upd' => 'financial',
        'upd_def' => 'financial',

    ];

    public function forApplication(
        int $applicationId,
        int $insuranceCompanyId
    ): array {
        $forms = DB::table('print_form_types')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $allowedIds = DB::table(
            'insurance_company_print_forms'
        )
            ->where('insurance_company_id', $insuranceCompanyId)
            ->pluck('print_form_type_id')
            ->map(fn($id): int => (int) $id)
            ->all();

        $templates = DB::table('print_form_templates')
            ->whereNull('insurance_company_id')
            ->where('is_active', true)
            ->get([
                'print_form_type_id',
                'file_path',
            ])
            ->groupBy('print_form_type_id');

        $result = [];

        foreach ($forms as $form) {
            $handler = self::HANDLERS[$form->code] ?? null;
            $formTemplates = $templates->get(
                $form->id,
                collect()
            );

            $hasTemplate = $formTemplates->count() === 1
                && $this->templateExists(
                    $form->id,
                    $formTemplates->first()->file_path
                );

            $template = $formTemplates->first();

            $allowed = in_array(
                (int) $form->id,
                $allowedIds,
                true
            );

            $canGenerate = $allowed
                && $hasTemplate
                && $handler !== null;

            $result[] = [
                'id' => (int) $form->id,
                'code' => $form->code,
                'name' => $form->name,
                'category' => $form->category,
                'supports_facsimile' =>
                    (bool) $form->supports_facsimile,

                'has_template' => $hasTemplate,
                'allowed_for_insurance' => $allowed,
                'handler' => $handler,
                'can_generate' => $canGenerate,
                'template_count' => $formTemplates->count(),
            ];
        }

        return $result;
    }

    public function categories(array $forms): array
    {
        $categories = [];

        foreach ($forms as $form) {
            if (($form['can_generate'] ?? false) !== true) {
                continue;
            }

            $categories[$form['category']] = true;
        }

        return $categories;
    }

    private function templateExists(
        int $formId,
        string $path
    ): bool {
        if (
            preg_match(
                '~^' . $formId . '/[a-f0-9-]{36}\.docx$~D',
                $path
            ) !== 1
        ) {
            return false;
        }

        return Storage::disk('print_templates')->exists($path);
    }
}