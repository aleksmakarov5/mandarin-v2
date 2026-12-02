<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\Documents\GeneratePrintFormSet;
use App\Models\Application;
use App\Models\PrintFormGeneration;
use App\Services\PrintForms\InvoiceFormContextBuilder;
use App\Services\PrintForms\InvoiceSourceBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use App\Services\PrintForms\PrintFormDocumentName;
use App\Services\PrintForms\PrintFormLogoApplier;
use App\Services\PrintForms\PrintFormCapabilityService;


class PrintFormGenerationController extends Controller
{
    public function capabilities(
        Request $request,
        int $applicationId,
        PrintFormCapabilityService $capabilities
    ): JsonResponse {
        $application = Application::query()
            ->with('insuranceCompany')
            ->findOrFail($applicationId);

        Gate::authorize('view', $application);
        Gate::authorize('viewDocuments', $application);
        Gate::authorize('manageDocuments', $application);

        $insuranceCompanyId = $application->insuranceCompany?->id;

        if ($insuranceCompanyId === null) {
            return response()->json([
                'data' => [
                    'forms' => [],
                    'categories' => [],
                ],
            ])->header('Cache-Control', 'private, no-store');
        }

        $forms = $capabilities->forApplication(
            (int) $application->id,
            (int) $insuranceCompanyId
        );

        return response()->json([
            'data' => [
                'forms' => $forms,
                'categories' => $capabilities->categories($forms),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
    public function options(
        Request $request,
        int $applicationId,
        InvoiceSourceBuilder $sourceBuilder,
        InvoiceFormContextBuilder $contextBuilder,
        PrintFormLogoApplier $logoApplier,
        PrintFormCapabilityService $capabilities
    ): JsonResponse {
        $application = Application::findOrFail($applicationId);
        $application->loadMissing([
            'insuranceCompany',
        ]);

        Gate::authorize('view', $application);
        Gate::authorize('viewDocuments', $application);
        Gate::authorize('manageDocuments', $application);


        $formList = $capabilities->forApplication(
            $applicationId,
            (int) $application->insuranceCompany?->id
        );

        $categories = $capabilities->categories($formList);
        $data = $request->validate([
            'document_date' => [
                'required',
                'date_format:Y-m-d',
            ],
        ]);

        $source = $sourceBuilder->build(
            $applicationId,
            $request->user()
        );

        $forms = $contextBuilder->build(
            $source,
            $data['document_date']
        );

        if ($forms === []) {
            throw ValidationException::withMessages([
                'form' => 'Нет доступных настроенных форм.',
            ]);
        }

        $documents = [];

        foreach ($forms as $code => $context) {
            $documents[] = [
                'code' => $code,
                'title' => PrintFormDocumentName::title(
                    $code,
                    $context,
                    $data['document_date']
                ),
            ];
        }

        return response()->json([
            'data' => [
                'documents' => $documents,
                'logo_available' => $logoApplier->available(
                    (int) $source['legal_entity_id']
                ),
                'available_forms' => $formList,
                'create_categories' => $categories,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
    public function store(
        Request $request,
        int $applicationId,
        InvoiceSourceBuilder $sourceBuilder,
        InvoiceFormContextBuilder $contextBuilder
    ): JsonResponse {
        $application = Application::findOrFail($applicationId);

        Gate::authorize('view', $application);
        Gate::authorize('viewDocuments', $application);
        Gate::authorize('manageDocuments', $application);

        $data = $request->validate([
            'request_key' => [
                'required',
                'uuid',
            ],

            'document_date' => [
                'required',
                'date_format:Y-m-d',
            ],

            'with_facsimile' => [
                'sometimes',
                'boolean',
            ],
            'with_logo' => [
                'sometimes',
                'boolean',
            ],
        ]);

        $withFacsimile = (bool) (
            $data['with_facsimile'] ?? false
        );
        $withLogo = (bool) ($data['with_logo'] ?? false);
        $requestHash = hash(
            'sha256',
            json_encode([
                'application_id' => $applicationId,
                'document_date' => $data['document_date'],
                'with_facsimile' => $withFacsimile,

                /*
                 * Без логотипа сохраняем совместимость
                 * с хешами ранее созданных операций.
                 */
                ...($withLogo ? ['with_logo' => true] : []),
            ], JSON_THROW_ON_ERROR)
        );

        $existing = PrintFormGeneration::query()
            ->where('request_key', $data['request_key'])
            ->first();

        if ($existing) {
            abort_unless(
                (int) $existing->application_id === $applicationId
                && (int) $existing->created_by_user_id
                === (int) $request->user()->id
                && hash_equals(
                    (string) $existing->request_hash,
                    $requestHash
                ),
                409,
                'Идентификатор операции уже использован '
                . 'для других параметров.'
            );

            if ($existing->status === 'pending') {
                GeneratePrintFormSet::dispatch($existing->id)
                    ->onQueue('document-previews');
            }

            return response()->json(
                $this->payload($existing),
                $existing->status === 'pending' ? 202 : 200
            )->header('Cache-Control', 'private, no-store');
        }

        /*
         * Здесь фиксируются:
         * дата документа;
         * рассчитанный набор форм;
         * версии активных шаблонов;
         * суммы и реквизиты на момент запроса.
         */
        $source = $sourceBuilder->build(
            $applicationId,
            $request->user()
        );

        if (
            $withLogo
            && !app(PrintFormLogoApplier::class)->available(
                (int) $source['legal_entity_id']
            )
        ) {
            throw ValidationException::withMessages([
                'with_logo' =>
                    'Логотип недоступен. Проверьте файл в карточке юрлица '
                    . 'или отключите добавление логотипа.',
            ]);
        }

        $forms = $contextBuilder->build(
            $source,
            $data['document_date']
        );

        if ($forms === []) {
            throw ValidationException::withMessages([
                'form' => 'Не удалось подготовить формы печати.',
            ]);
        }

        $formCodes = array_values(array_keys($forms));

        $generation = DB::transaction(function () use ($data, $requestHash, $applicationId, $request, $withFacsimile, $withLogo, $formCodes, $forms, $source): PrintFormGeneration {
            /*
             * Сериализуем создание операций внутри одного дела.
             */
            $lockedApplication = Application::query()
                ->lockForUpdate()
                ->findOrFail($applicationId);

            Gate::authorize('view', $lockedApplication);
            Gate::authorize('viewDocuments', $lockedApplication);
            Gate::authorize('manageDocuments', $lockedApplication);
            /*
             * Повторно проверяем отсутствие операции внутри
             * транзакции на случай двух параллельных запросов.
             */
            $existing = PrintFormGeneration::query()
                ->lockForUpdate()
                ->where('request_key', $data['request_key'])
                ->first();

            if ($existing) {
                abort_unless(
                    (int) $existing->application_id === $applicationId
                    && (int) $existing->created_by_user_id
                    === (int) $request->user()->id
                    && hash_equals(
                        (string) $existing->request_hash,
                        $requestHash
                    ),
                    409,
                    'Идентификатор операции уже использован.'
                );

                return $existing;
            }

            return PrintFormGeneration::create([
                'request_key' => $data['request_key'],
                'request_hash' => $requestHash,

                'application_id' => $applicationId,
                'created_by_user_id' => $request->user()->id,

                'status' => 'pending',
                'form_codes' => $formCodes,
                'document_date' => $data['document_date'],
                'with_facsimile' => $withFacsimile,

                /*
                 * Храним только то, что понадобится генератору.
                 * Исходный источник можно не сохранять целиком:
                 * контексты уже содержат зафиксированные данные.
                 */
                'payload' => [
                    'forms' => $forms,
                    'legal_entity_id' => (int) $source['legal_entity_id'],
                    'with_logo' => $withLogo,
                ],
            ]);
        });

        if ($generation->status === 'pending') {
            GeneratePrintFormSet::dispatch($generation->id)
                ->onQueue('document-previews');
        }

        return response()->json(
            $this->payload($generation),
            202
        )->header('Cache-Control', 'private, no-store');
    }

    public function show(
        Request $request,
        int $applicationId,
        int $generationId
    ): JsonResponse {
        $application = Application::findOrFail($applicationId);

        Gate::authorize('view', $application);
        Gate::authorize('viewDocuments', $application);

        $generation = PrintFormGeneration::query()
            ->where('application_id', $applicationId)
            ->findOrFail($generationId);

        return response()->json(
            $this->payload($generation)
        )->header('Cache-Control', 'private, no-store');
    }

    private function payload(
        PrintFormGeneration $generation
    ): array {
        return [
            'data' => [
                'id' => (int) $generation->id,
                'status' => $generation->status,
                'form_codes' => $generation->form_codes,
                'document_date' =>
                    $generation->document_date?->format('Y-m-d'),
                'with_facsimile' =>
                    (bool) $generation->with_facsimile,
                'result' => $generation->result,
                'error' => $generation->error,
                'started_at' =>
                    $generation->started_at?->toIso8601String(),
                'finished_at' =>
                    $generation->finished_at?->toIso8601String(),
            ],
        ];
    }
}