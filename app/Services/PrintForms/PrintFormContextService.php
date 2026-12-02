<?php

namespace App\Services\PrintForms;

use App\Models\Application;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PrintFormContextService
{
    public function __construct(
        private InvoiceSourceBuilder $invoiceSourceBuilder,
        private InvoiceFormContextBuilder $invoiceContextBuilder,
        private StandardPrintFormSourceBuilder $standardSourceBuilder,
        private StandardPrintFormContextBuilder $standardContextBuilder,
        private PrintFormCapabilityService $capabilities
    ) {
    }

    public function options(
        int $applicationId,
        User $user,
        string $category,
        string $documentDate
    ): array {
        $application = Application::query()
            ->with('insuranceCompany')
            ->findOrFail($applicationId);

        $insuranceCompanyId = $application->insuranceCompany?->id;

        if (!$insuranceCompanyId) {
            throw new RuntimeException(
                'У дела не назначена страховая компания.'
            );
        }

        $available = $this->availableForms(
            $applicationId,
            (int) $insuranceCompanyId,
            $category
        );

        if ($available === []) {
            return [
                'documents' => [],
                'legal_entity_id' => null,
                'available_forms' => [],
            ];
        }

        /*
         * closing — это связанный комплект:
         * sch + zn + sch_def при наличии дефектовки.
         */
        if ($category === 'closing') {
            $source = $this->invoiceSourceBuilder->build(
                $applicationId,
                $user
            );

            $forms = $this->invoiceContextBuilder->build(
                $source,
                $documentDate
            );

            return [
                'documents' => $this->titles(
                    $forms,
                    $documentDate
                ),

                'legal_entity_id' =>
                    (int) $source['legal_entity_id'],

                'available_forms' => $available,
            ];
        }

        $source = $this->standardSourceBuilder->build(
            $applicationId,
            $user
        );

        $documents = [];

        foreach ($available as $form) {
            $code = (string) $form['code'];

            if ($code === 'sch') {
                $source = $this->invoiceSourceBuilder->build(
                    $applicationId,
                    $user
                );

                $invoiceForms = $this->invoiceContextBuilder->build(
                    $source,
                    $documentDate
                );

                $context = $invoiceForms['sch'] ?? null;
                $legalEntityId = (int) $source['legal_entity_id'];
            } else {
                $prepared = $this->buildSingleForm(
                    $applicationId,
                    $user,
                    $code,
                    $documentDate
                );

                $context = $prepared['context'];
                $legalEntityId = $prepared['legal_entity_id'];
            }

            if (!is_array($context)) {
                continue;
            }

            $documents[] = [
                'code' => $code,
                'title' => PrintFormDocumentName::title(
                    $code,
                    $context,
                    $documentDate
                ),
            ];
        }

        return [
            'documents' => $documents,
            'legal_entity_id' =>
                (int) $source['legal_entity_id'],

            'available_forms' => $available,
        ];
    }

    public function build(
        int $applicationId,
        User $user,
        string $category,
        ?string $formCode,
        string $documentDate
    ): array {
        if ($category === 'closing') {
            if (
                $formCode !== null

            ) {
                throw new RuntimeException(
                    'Для закрывающих документов создаётся комплект счёта.'
                );
            }

            $source = $this->invoiceSourceBuilder->build(
                $applicationId,
                $user
            );

            $forms = $this->invoiceContextBuilder->build(
                $source,
                $documentDate
            );

            return [
                'forms' => $forms,
                'legal_entity_id' =>
                    (int) $source['legal_entity_id'],
            ];
        }

        if (
            $formCode === null
            || $formCode === ''
        ) {
            throw new RuntimeException(
                'Не выбрана печатная форма.'
            );
        }

        $application = Application::query()
            ->with('insuranceCompany')
            ->findOrFail($applicationId);

        $insuranceCompanyId = $application->insuranceCompany?->id;

        if (!$insuranceCompanyId) {
            throw new RuntimeException(
                'У дела не назначена страховая компания.'
            );
        }

        $available = $this->availableForms(
            $applicationId,
            (int) $insuranceCompanyId,
            $category
        );

        $form = collect($available)->first(
            static fn(array $item): bool =>
                (string) $item['code'] === $formCode
        );

        if (!$form) {
            throw new RuntimeException(
                'Форма недоступна для этого дела.'
            );
        }

        $source = $this->standardSourceBuilder->build(
            $applicationId,
            $user
        );

        $context = $this->standardContextBuilder->build(
            $source,
            $formCode,
            $documentDate
        );

        /*
         * Генератор использует template из контекста
         * для фиксации версии шаблона.
         */
        $context['template'] = $this->template(
            $formCode
        );

        return [
            'forms' => [
                $formCode => $context,
            ],
            'legal_entity_id' =>
                (int) $source['legal_entity_id'],
        ];
    }

    private function availableForms(
        int $applicationId,
        int $insuranceCompanyId,
        string $category
    ): array {
        return array_values(array_filter(
            $this->capabilities->forApplication(
                $applicationId,
                $insuranceCompanyId
            ),
            static fn(array $form): bool =>
                ($form['category'] ?? null) === $category
                && ($form['can_generate'] ?? false) === true
        ));
    }

    private function titles(
        array $forms,
        string $documentDate
    ): array {
        $result = [];

        foreach ($forms as $code => $context) {
            $result[] = [
                'code' => $code,
                'title' => PrintFormDocumentName::title(
                    $code,
                    $context,
                    $documentDate
                ),
            ];
        }

        return $result;
    }

    private function template(string $code): array
    {
        $form = DB::table('print_form_types')
            ->where('code', $code)
            ->where('is_active', true)
            ->first();

        if (!$form) {
            throw new RuntimeException(
                "Форма {$code} отсутствует или отключена."
            );
        }

        $templates = DB::table('print_form_templates')
            ->where('print_form_type_id', $form->id)
            ->whereNull('insurance_company_id')
            ->where('is_active', true)
            ->get();

        if ($templates->count() !== 1) {
            throw new RuntimeException(
                "Для {$code} должен быть ровно один "
                . 'активный общий шаблон.'
            );
        }

        $template = $templates->first();
        $path = (string) $template->file_path;

        if (
            preg_match(
                '~^' . (int) $form->id
                . '/[a-f0-9-]{36}\.docx$~D',
                $path
            ) !== 1
            || !Storage::disk('print_templates')->exists($path)
        ) {
            throw new RuntimeException(
                "Файл шаблона {$code} недоступен."
            );
        }

        return [
            'form_id' => (int) $form->id,
            'template_id' => (int) $template->id,
            'version' => (int) $template->version,
            'disk' => 'print_templates',
            'path' => $path,
            'supports_facsimile' =>
                (bool) $form->supports_facsimile,
        ];
    }
    private function handlerFor(string $code): string
    {
        return match ($code) {
            'sch' => 'invoice_bundle',

            'dk',
            'if',
            'sogl',
            'ap',
            'ap_osmotr',
            'as' => 'standard',

            'ds',
            'hda',
            'rv' => 'standard_rows',

            'pzn',
            'avr',
            'upd',
            'upd_def' => 'financial',

            default => throw new RuntimeException(
                "Форма {$code} пока не подключена."
            ),
        };
    }
    private function availableForm(
        int $applicationId,
        int $insuranceCompanyId,
        string $category,
        string $code
    ): ?array {
        $forms = $this->capabilities->forApplication(
            $applicationId,
            $insuranceCompanyId
        );

        return collect($forms)->first(
            static fn(array $form): bool =>
                (string) ($form['code'] ?? '') === $code
                && (string) ($form['category'] ?? '') === $category
                && ($form['can_generate'] ?? false) === true
        );
    }

    private function buildSingleForm(
        int $applicationId,
        User $user,
        string $category,
        string $code,
        string $documentDate
    ): array {
        $application = Application::query()
            ->with('insuranceCompany')
            ->findOrFail($applicationId);

        $insuranceCompanyId = (int) (
            $application->insuranceCompany?->id
        );

        if ($insuranceCompanyId <= 0) {
            throw new RuntimeException(
                'У дела не назначена страховая компания.'
            );
        }

        $form = $this->availableForm(
            $applicationId,
            $insuranceCompanyId,
            (string) $application->document_category,
            $code
        );

        /*
         * Если category в Application отсутствует,
         * передавайте категорию отдельным параметром.
         */
        if (!$form) {
            $form = collect(
                $this->capabilities->forApplication(
                    $applicationId,
                    $insuranceCompanyId
                )
            )->first(
                    static fn(array $item): bool =>
                        ($item['code'] ?? null) === $code
                        && ($item['can_generate'] ?? false) === true
                );
        }

        if (!$form) {
            throw new RuntimeException(
                "Форма {$code} недоступна для этого дела."
            );
        }

        $handler = $this->handlerFor($code);

        if ($handler === 'standard' || $handler === 'standard_rows') {
            $source = $this->standardSourceBuilder->build(
                $applicationId,
                $user
            );

            $context = $this->standardContextBuilder->build(
                $source,
                $code,
                $documentDate
            );

            $context['template'] = $this->template($code);

            return [
                'context' => $context,
                'legal_entity_id' => (int) $source['legal_entity_id'],
            ];
        }

        if ($handler === 'financial') {
            $source = $this->invoiceSourceBuilder->build(
                $applicationId,
                $user
            );

            $context = app(
                FinancialPrintFormContextBuilder::class
            )->build(
                    $source,
                    $code,
                    $documentDate
                );

            $context['template'] = $this->template($code);

            return [
                'context' => $context,
                'legal_entity_id' => (int) $source['legal_entity_id'],
            ];
        }

        throw new RuntimeException(
            "Неизвестный обработчик формы {$code}."
        );
    }
}