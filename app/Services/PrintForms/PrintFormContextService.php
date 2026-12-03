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
        private FinancialPrintFormContextBuilder $financialContextBuilder,
        private PrintFormCapabilityService $capabilities,
        private PznPartsReportContextBuilder $pznPartsReport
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

        $documents = [];
        $legalEntityId = null;

        foreach ($available as $form) {
            $code = (string) $form['code'];

            $prepared = $this->buildSingleForm(
                applicationId: $applicationId,
                user: $user,
                category: $category,
                code: $code,
                documentDate: $documentDate
            );

            $context = $prepared['context'];
            $legalEntityId = (int) $prepared['legal_entity_id'];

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
            'legal_entity_id' => $legalEntityId,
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
        /*
         * Старый сценарий:
         * пустой form_code или sch создают комплект
         * sch + zn + sch_def.
         */
        if (
            $category === 'closing'
            && $formCode === 'closing_package'
        ) {
            return $this->buildClosingPackage(
                applicationId: $applicationId,
                user: $user,
                documentDate: $documentDate
            );
        }
        if (
            $category === 'closing'
            && (
                $formCode === null
                || $formCode === ''
            )
        ) {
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
                'legal_entity_id' => (int) $source['legal_entity_id'],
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

        /*
         * Все самостоятельные формы, включая pzn, avr,
         * upd и upd_def, проходят единый buildSingleForm().
         * Там проверяются категория, разрешение СК,
         * активный шаблон и обработчик.
         */
        $prepared = $this->buildSingleForm(
            applicationId: $applicationId,
            user: $user,
            category: $category,
            code: $formCode,
            documentDate: $documentDate
        );

        return [
            'forms' => array_merge(
                [$formCode => $prepared['context']],
                $prepared['attachments'] ?? []
            ),
            'legal_entity_id' => (int) $prepared['legal_entity_id'],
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

        /*
         * Важно: используется переданный $category.
         * Не обращаемся к несуществующему
         * $application->document_category.
         */
        $form = $this->availableForm(
            applicationId: $applicationId,
            insuranceCompanyId: $insuranceCompanyId,
            category: $category,
            code: $code
        );

        if (!$form) {
            throw new RuntimeException(
                "Форма {$code} недоступна для этого дела."
            );
        }

        $handler = $this->handlerFor($code);

        if ($handler === 'invoice_bundle') {
            $source = $this->invoiceSourceBuilder->build(
                $applicationId,
                $user
            );

            $invoiceForms = $this->invoiceContextBuilder->build(
                $source,
                $documentDate
            );

            $context = $invoiceForms[$code] ?? null;

            if (!is_array($context)) {
                throw new RuntimeException(
                    "В счётном контексте отсутствует форма {$code}."
                );
            }

            return [
                'context' => $context,
                'legal_entity_id' =>
                    (int) $source['legal_entity_id'],
            ];
        }

        if (
            $handler === 'standard'
            || $handler === 'standard_rows'
        ) {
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
                'legal_entity_id' =>
                    (int) ($source['legal_entity_id'] ?? 0),
            ];
        }

        if ($handler === 'financial') {
            $source = $this->invoiceSourceBuilder->build(
                $applicationId,
                $user
            );

            $context = $this->financialContextBuilder->build(
                $source,
                $code,
                $documentDate
            );

            $context['template'] = $this->template($code);

            return [
                'context' => $context,
                'legal_entity_id' =>
                    (int) $source['legal_entity_id'],
                'attachments' => $code === 'pzn'
                    ? $this->pznPartsReport->attachments($source, $context, $documentDate)
                    : [],
            ];
        }

        throw new RuntimeException(
            "Неизвестный обработчик формы {$code}."
        );
    }

    private function buildClosingPackage(
        int $applicationId,
        User $user,
        string $documentDate
    ): array {
        /*
         * Один общий источник данных для всего пакета.
         * Здесь также выполняются проверки доступа,
         * предусмотренные InvoiceSourceBuilder.
         */
        $source = $this->invoiceSourceBuilder->build(
            $applicationId,
            $user
        );

        $insuranceCompanyId = (int) (
            $source['insurance_company_id'] ?? 0
        );

        $legalEntityId = (int) (
            $source['legal_entity_id'] ?? 0
        );

        if ($insuranceCompanyId <= 0 || $legalEntityId <= 0) {
            throw new RuntimeException(
                'Не определена страховая компания '
                . 'или юридическое лицо пакета.'
            );
        }

        $availableCodes = array_column(
            $this->availableForms(
                $applicationId,
                $insuranceCompanyId,
                'closing'
            ),
            'code'
        );

        if (!in_array('sch', $availableCodes, true)) {
            throw new RuntimeException(
                'Нельзя создать пакет: форма sch недоступна '
                . 'для этого дела.'
            );
        }

        /*
         * Напрямую вызываем проверенный сборщик комплекта:
         * sch + zn + sch_def при положительной дефектовке.
         *
         * Не вызываем здесь PrintFormContextService::build().
         */
        $forms = $this->invoiceContextBuilder->build(
            $source,
            $documentDate
        );

        if (
            !is_array($forms['sch'] ?? null)
            || !is_array($forms['zn'] ?? null)
        ) {
            throw new RuntimeException(
                'InvoiceFormContextBuilder не вернул sch и zn. '
                . 'Получены ключи: '
                . implode(', ', array_keys($forms))
            );
        }

        $additionalCodes = [
            'avr',
            'upd',
        ];

        /*
         * Условие дефектовки совпадает с условием
         * уже подготовленного счётного комплекта.
         */
        if (isset($forms['sch_def'])) {
            $additionalCodes[] = 'upd_def';
        }

        /*
         * Сначала проверяем доступность всех дополнительных форм.
         * Молча пропускать недоступный документ нельзя.
         */
        foreach ($additionalCodes as $code) {
            if (!in_array($code, $availableCodes, true)) {
                throw new RuntimeException(
                    "Нельзя создать полный пакет: форма {$code} "
                    . 'не разрешена для СК, отключена '
                    . 'или не имеет доступного шаблона.'
                );
            }
        }

        /*
         * Финансовые документы получают тот же $source,
         * что счёт и заказ-наряд.
         */
        foreach ($additionalCodes as $code) {
            $context = $this->financialContextBuilder->build(
                $source,
                $code,
                $documentDate
            );

            $context['template'] = $this->template($code);

            $forms[$code] = $context;
        }

        /*
         * Явный порядок и состав пакета.
         * ПЗН сюда не включается.
         */
        $orderedForms = [];

        foreach ([
            'sch',
            'zn',
            'sch_def',
            'avr',
            'upd',
            'upd_def',
        ] as $code) {
            if (isset($forms[$code])) {
                $orderedForms[$code] = $forms[$code];
            }
        }

        return [
            'forms' => $orderedForms,
            'legal_entity_id' => $legalEntityId,
        ];
    }
}