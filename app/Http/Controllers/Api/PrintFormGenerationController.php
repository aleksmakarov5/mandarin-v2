<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\Documents\GeneratePrintFormSet;
use App\Models\Application;
use App\Models\PrintFormGeneration;
use App\Services\PrintForms\PrintFormCapabilityService;
use App\Services\PrintForms\PrintFormContextService;
use App\Services\PrintForms\PrintFormDocumentName;
use App\Services\PrintForms\PrintFormLogoApplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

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
        PrintFormContextService $contextService,
        PrintFormLogoApplier $logoApplier
    ): JsonResponse {
        $application = Application::query()
            ->with('insuranceCompany')
            ->findOrFail($applicationId);

        Gate::authorize('view', $application);
        Gate::authorize('viewDocuments', $application);
        Gate::authorize('manageDocuments', $application);

        $data = $request->validate([
            'document_date' => [
                'required',
                'date_format:Y-m-d',
            ],

            'category' => [
                'sometimes',
                'string',
                'in:client,movement,closing',
            ],
        ]);

        $category = $data['category'] ?? 'closing';

        $options = $contextService->options(
            (int) $application->id,
            $request->user(),
            $category,
            $data['document_date']
        );

        $documents = $options['documents'] ?? [];
        $legalEntityId = $options['legal_entity_id'] ?? null;

        return response()->json([
            'data' => [
                'documents' => $documents,

                'available_forms' =>
                    $options['available_forms'] ?? [],

                'create_categories' => $documents !== []
                    ? [$category => true]
                    : [],

                'logo_available' => $legalEntityId !== null
                    && $logoApplier->available(
                        (int) $legalEntityId
                    ),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(
        Request $request,
        int $applicationId,
        PrintFormContextService $contextService,
        PrintFormLogoApplier $logoApplier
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

            'category' => [
                'sometimes',
                'string',
                'in:client,movement,closing',
            ],

            'form_code' => [
                'nullable',
                'string',
                'max:64',
                'regex:/^[a-z][a-z0-9_]*$/D',
            ],

            'with_facsimile' => [
                'sometimes',
                'boolean',
            ],

            'with_logo' => [
                'sometimes',
                'boolean',
            ],
            'form_code' => [
                'nullable',
                'string',
                'max:64',
                'regex:/^[a-z][a-z0-9_]*$/D',
            ],
        ]);

        $category = $data['category'] ?? 'closing';

        $formCode = isset($data['form_code'])
            ? trim((string) $data['form_code'])
            : null;

        if ($formCode === '') {
            $formCode = null;
        }

        /*
         * Для closing form_code не нужен:
         * создаётся весь связанный комплект sch + zn
         * и, при наличии дефектовки, sch_def.
         */


        /*
         * Для client и movement форма должна быть выбрана явно.
         */
        if (
            $category !== 'closing'
            && $formCode === null
        ) {
            throw ValidationException::withMessages([
                'form_code' =>
                    'Выберите печатную форму.',
            ]);
        }

        $withFacsimile = (bool) (
            $data['with_facsimile'] ?? false
        );

        $withLogo = (bool) (
            $data['with_logo'] ?? false
        );

        /*
         * Сохраняем совместимость со старыми операциями:
         * старый closing-запрос без category/form_code
         * имеет прежний состав хеша.
         */
        $hashData = [
            'application_id' => $applicationId,
            'document_date' => $data['document_date'],
            'with_facsimile' => $withFacsimile,
        ];

        $isLegacyInvoiceRequest = (
            $category === 'closing'
            && $formCode === null
        );

        if ($isLegacyInvoiceRequest) {
            if ($withLogo) {
                $hashData['with_logo'] = true;
            }
        } else {
            $hashData['category'] = $category;
            $hashData['form_code'] = $formCode;
            $hashData['with_logo'] = $withLogo;
        }

        $requestHash = hash(
            'sha256',
            json_encode(
                $hashData,
                JSON_THROW_ON_ERROR
            )
        );

        /*
         * Идемпотентный повтор уже созданной операции.
         */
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

            /*
             * Если задача не была поставлена в очередь,
             * повторный запрос восстанавливает цепочку.
             */
            if ($existing->status === 'pending') {
                GeneratePrintFormSet::dispatch($existing->id)
                    ->onQueue('document-previews');
            }

            return response()->json(
                $this->payload($existing),
                $existing->status === 'pending'
                ? 202
                : 200
            )->header('Cache-Control', 'private, no-store');
        }

        /*
         * Контекстный сервис сам:
         *
         * - проверит доступность формы;
         * - выберет нужный источник;
         * - проверит активный шаблон;
         * - подготовит формы и версии шаблонов.
         */
        $prepared = $contextService->build(
            $applicationId,
            $request->user(),
            $category,
            $formCode,
            $data['document_date']
        );

        $forms = $prepared['forms'] ?? [];
        $legalEntityId = (int) (
            $prepared['legal_entity_id'] ?? 0
        );

        if (
            !is_array($forms)
            || $forms === []
        ) {
            throw ValidationException::withMessages([
                'form' =>
                    'Не удалось подготовить печатную форму.',
            ]);
        }

        if ($legalEntityId <= 0) {
            throw ValidationException::withMessages([
                'form' =>
                    'Не определено юридическое лицо исполнителя.',
            ]);
        }

        if (
            $withLogo
            && !$logoApplier->available($legalEntityId)
        ) {
            throw ValidationException::withMessages([
                'with_logo' =>
                    'Логотип недоступен. Проверьте файл в карточке юрлица '
                    . 'или отключите добавление логотипа.',
            ]);
        }

        $formCodes = array_values(array_keys($forms));

        $generation = DB::transaction(
            function () use ($data, $requestHash, $applicationId, $request, $category, $formCode, $withFacsimile, $withLogo, $formCodes, $forms, $legalEntityId): PrintFormGeneration {
                /*
                 * Сериализуем операции генерации внутри дела.
                 */
                $lockedApplication = Application::query()
                    ->lockForUpdate()
                    ->findOrFail($applicationId);

                Gate::forUser($request->user())->authorize(
                    'view',
                    $lockedApplication
                );

                Gate::forUser($request->user())->authorize(
                    'viewDocuments',
                    $lockedApplication
                );

                Gate::forUser($request->user())->authorize(
                    'manageDocuments',
                    $lockedApplication
                );

                $existing = PrintFormGeneration::query()
                    ->lockForUpdate()
                    ->where('request_key', $data['request_key'])
                    ->first();

                if ($existing) {
                    abort_unless(
                        (int) $existing->application_id
                        === $applicationId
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

                if (
                    $formCode === 'closing_package'
                    && $category !== 'closing'
                ) {
                    throw ValidationException::withMessages([
                        'form_code' =>
                            'Полный пакет доступен только '
                            . 'в закрывающих документах.',
                    ]);
                }

                return PrintFormGeneration::create([
                    'request_key' => $data['request_key'],
                    'request_hash' => $requestHash,

                    'application_id' => $applicationId,
                    'created_by_user_id' =>
                        $request->user()->id,

                    'status' => 'pending',

                    'form_codes' => $formCodes,
                    'document_date' =>
                        $data['document_date'],
                    'with_facsimile' => $withFacsimile,

                    'payload' => [
                        'forms' => $forms,
                        'category' => $category,
                        'form_code' => $formCode,
                        'legal_entity_id' => $legalEntityId,
                        'with_logo' => $withLogo,
                    ],
                ]);
            }
        );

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
                'category' => $generation->payload['category']
                    ?? 'closing',
                'form_code' => $generation->payload['form_code']
                    ?? null,
                'form_codes' => $generation->form_codes,

                'document_date' =>
                    $generation->document_date?->format('Y-m-d'),

                'with_facsimile' =>
                    (bool) $generation->with_facsimile,

                'with_logo' =>
                    (bool) (
                        $generation->payload['with_logo']
                        ?? false
                    ),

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