<?php

namespace App\Services\PrintForms;

use App\Models\Application;
use App\Models\User;
use App\Services\ApplicationFinanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class InvoiceSourceBuilder
{
    public function __construct(
        private ApplicationFinanceService $financeService
    ) {
    }

    /**
     * Подготавливает внутренние данные комплекта sch + zn.
     *
     * Не создаёт документы и не меняет статусы дела.
     * Результат не предназначен для прямой выдачи в API.
     */
    public function build(
        int $applicationId,
        User $user
    ): array {
        return DB::transaction(function () use ($applicationId, $user): array {
            $application = Application::query()
                ->findOrFail($applicationId);

            Gate::forUser($user)->authorize(
                'view',
                $application
            );

            Gate::forUser($user)->authorize(
                'viewDocuments',
                $application
            );

            Gate::forUser($user)->authorize(
                'viewFinance',
                $application
            );

            $application->loadMissing([
                'insuranceCompany',
                'ourCompany.legalEntity',
                'city',
            ]);

            $insurance = $application->insuranceCompany;
            $legalEntity = $application->ourCompany?->legalEntity;

            if (!$insurance) {
                throw new RuntimeException(
                    'У дела не назначена страховая компания.'
                );
            }

            if (!$legalEntity) {
                throw new RuntimeException(
                    'У филиала дела не назначено юридическое лицо.'
                );
            }

            /*
             * NULL означает отсутствие настройки.
             * Нулевая ставка НДС допустима.
             */
            if ($legalEntity->nds_rate === null) {
                throw new RuntimeException(
                    'У юридического лица не настроена ставка НДС.'
                );
            }

            /*
             * Проверяем наличие сметы и отсутствие дублей.
             * Не подменяем отсутствие сметы нулевым счётом.
             */
            $estimates = DB::table('estimates')
                ->where('application_id', $application->id)
                ->limit(2)
                ->get();

            if ($estimates->isEmpty()) {
                throw new RuntimeException(
                    'Сначала необходимо создать смету дела.'
                );
            }

            if ($estimates->count() > 1) {
                throw new RuntimeException(
                    'У дела несколько смет. '
                    . 'Перед созданием счёта устраните дубли.'
                );
            }

            $financeResult = $this->financeService->calculate(
                $application,
                $user
            );

            $finance = $financeResult['data'] ?? null;

            if (!is_array($finance)) {
                throw new RuntimeException(
                    'Финансовый сервис не вернул массив data.'
                );
            }

            foreach (['approved', 'planned'] as $section) {
                if (!is_array($finance[$section] ?? null)) {
                    throw new RuntimeException(
                        "В финансовом расчёте отсутствует раздел {$section}."
                    );
                }
            }

            $includeDefect = $this->hasApprovedDefect($finance);

            $templates = $this->resolveTemplates(
                (int) $insurance->id,
                $includeDefect
            );

            return [
                'application_id' => (int) $application->id,
                'insurance_company_id' => (int) $insurance->id,
                'legal_entity_id' => (int) $legalEntity->id,
                'numbers' => $this->buildDocumentNumbers($application),

                'include_defect' => $includeDefect,

                /*
                 * Внутренние исходные данные.
                 * getAttributes() не добавляет таймеры модели
                 * и не запускает её toArray().
                 */
                'application' => $application->getAttributes(),
                'insurance' => $insurance->getAttributes(),
                'legal_entity' => $legalEntity->getAttributes(),

                'estimate' => (array) $estimates->first(),

                'parts' => DB::table('spare_parts')
                    ->where('application_id', $application->id)
                    ->orderBy('id')
                    ->get()
                    ->map(fn($row): array => (array) $row)
                    ->all(),

                'works' => DB::table('works')
                    ->where('application_id', $application->id)
                    ->orderBy('id')
                    ->get()
                    ->map(fn($row): array => (array) $row)
                    ->all(),

                /*
                 * Только нужные разделы финансов.
                 * Не включаем собственную зарплату пользователя.
                 */
                'finance' => [
                    'approved' => $finance['approved'],
                    'planned' => $finance['planned'],
                ],

                'warnings' => $financeResult['warnings'] ?? [],

                /*
                 * Фиксируем выбранные версии для обоих файлов.
                 * Генератор впоследствии использует именно их.
                 */
                'templates' => $templates,
            ];
        });
    }

    private function resolveTemplates(
        int $insuranceCompanyId,
        bool $includeDefect
    ): array {
        /*
         * На первом этапе комплект задан явно:
         * sch — основная форма;
         * zn — обязательное приложение.
         *
         * Дополнительная миграция связи сейчас не требуется.
         */
        $codes = ['sch', 'zn'];

        if ($includeDefect) {
            $codes[] = 'sch_def';
        }
        $forms = DB::table('print_form_types')
            ->whereIn('code', $codes)
            ->get()
            ->keyBy('code');

        foreach ($codes as $code) {
            $form = $forms->get($code);

            if (!$form || !(bool) $form->is_active) {
                throw new RuntimeException(
                    "Форма {$code} отсутствует или отключена."
                );
            }
        }

        /*
         * СК разрешает создание счёта.
         * Отдельное разрешение на zn не требуется:
         * приложение нельзя создавать самостоятельно.
         */
        $invoiceAllowed = DB::table(
            'insurance_company_print_forms'
        )
            ->where('insurance_company_id', $insuranceCompanyId)
            ->where('print_form_type_id', $forms->get('sch')->id)
            ->exists();

        if (!$invoiceAllowed) {
            throw new RuntimeException(
                'Для страховой компании не разрешена форма sch.'
            );
        }

        $disk = Storage::disk('print_templates');
        $result = [];

        foreach ($codes as $code) {
            $form = $forms->get($code);

            $templates = DB::table('print_form_templates')
                ->where('print_form_type_id', $form->id)
                ->whereNull('insurance_company_id')
                ->where('is_active', true)
                ->limit(2)
                ->get();

            if ($templates->count() !== 1) {
                throw new RuntimeException(
                    "Для {$code} должен быть ровно один "
                    . 'текущий общий шаблон.'
                );
            }

            $template = $templates->first();

            /*
             * Разрешаем только пути нового закрытого хранилища.
             */
            $pattern = '~^'
                . (int) $form->id
                . '/[a-f0-9-]{36}\.docx$~D';

            if (
                preg_match($pattern, $template->file_path) !== 1
                || !$disk->exists($template->file_path)
            ) {
                throw new RuntimeException(
                    "Файл текущего шаблона {$code} недоступен."
                );
            }

            $result[$code] = [
                'form_id' => (int) $form->id,
                'template_id' => (int) $template->id,
                'version' => (int) $template->version,
                'disk' => 'print_templates',
                'path' => $template->file_path,
                'supports_facsimile' =>
                    (bool) $form->supports_facsimile,
            ];
        }

        return $result;
    }

    private function hasApprovedDefect(array $finance): bool
    {
        $approved = $finance['approved'] ?? [];

        if (($approved['is_split'] ?? false) !== true) {
            return false;
        }

        return isset($approved['defect'])
            && is_int($approved['defect'])
            && $approved['defect'] > 0;
    }

    private function buildDocumentNumbers(
        Application $application
    ): array {
        $cityName = trim((string) (
            $application->city?->name
            ?? $application->city?->city
            ?? $application->getRawOriginal('city')
            ?? ''
        ));

        if ($cityName === '') {
            throw new RuntimeException(
                'Невозможно сформировать номер документа: '
                . 'у дела не указан город.'
            );
        }

        $cityLetter = mb_strtoupper(
            mb_substr($cityName, 0, 1, 'UTF-8'),
            'UTF-8'
        );

        $mainNumber = sprintf(
            'MG-%d/%s',
            (int) $application->id,
            $cityLetter
        );

        return [
            'main' => $mainNumber,
            'defect' => $mainNumber . '-1',
        ];
    }
}