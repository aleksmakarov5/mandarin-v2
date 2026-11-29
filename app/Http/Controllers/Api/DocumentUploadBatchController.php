<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\StoreDocumentUploadBatchRequest;
use App\Models\Application;
use App\Models\DocumentUploadBatch;
use App\Services\Documents\DocumentUploadBatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;

class DocumentUploadBatchController extends Controller
{
    public function store(
        StoreDocumentUploadBatchRequest $request,
        int $applicationId,
        DocumentUploadBatchService $service
    ): JsonResponse {
        $application = Application::findOrFail($applicationId);

        Gate::authorize('view', $application);
        Gate::authorize('manageDocuments', $application);

        $result = $service->create(
            $application,
            $request->user(),
            $request->validated()
        );

        return response()
            ->json(
                $this->payload($result['batch']),
                $result['created'] ? 201 : 200
            )
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(
        Request $request,
        int $applicationId,
        int $batchId
    ): JsonResponse {
        $application = Application::findOrFail($applicationId);

        Gate::authorize('view', $application);
        Gate::authorize('manageDocuments', $application);

        /*
         * Пользователь получает состояние собственных
         * транспортных пакетов, а не чужой очереди загрузки.
         */
        $batch = DocumentUploadBatch::query()
            ->where('application_id', $applicationId)
            ->where('created_by_user_id', $request->user()->id)
            ->with('items')
            ->findOrFail($batchId);

        return response()
            ->json($this->payload($batch))
            ->header('Cache-Control', 'private, no-store');
    }

    private function payload(DocumentUploadBatch $batch): array
    {
        $context = $batch->context ?? [];

        $chunkSize = (int) (
            $context['chunk_size_bytes']
            ?? config('documents.uploads.chunk_size_bytes')
        );

        return [
            'data' => [
                'id' => (int) $batch->id,
                'application_id' => (int) $batch->application_id,

                'document_id' => $batch->document_id !== null
                    ? (int) $batch->document_id
                    : null,

                'document_type_id' =>
                    $batch->document_type_id !== null
                    ? (int) $batch->document_type_id
                    : null,

                'batch_type' => $batch->batch_type,
                'status' => $batch->status,

                'total_count' => (int) $batch->total_count,
                'uploaded_count' => (int) $batch->uploaded_count,
                'processed_count' => (int) $batch->processed_count,
                'failed_count' => (int) $batch->failed_count,

                'total_bytes' =>
                    (int) ($context['total_bytes'] ?? 0),

                'chunk_size_bytes' => $chunkSize,

                'parallel_files' => (int) config(
                    'documents.uploads.parallel_files',
                    2
                ),

                'items' => $batch->items->map(
                    fn($item): array => [
                        'id' => (int) $item->id,
                        'client_file_key' => $item->client_file_key,
                        'original_name' => $item->original_name,
                        'file_size' => (int) $item->file_size,
                        'status' => $item->status,

                        'chunks_count' => intdiv(
                            (int) $item->file_size
                            + $chunkSize - 1,
                            $chunkSize
                        ),
                    ]
                )->values(),
            ],
        ];
    }
    public function status(
        Request $request,
        int $applicationId,
        int $batchId
    ): JsonResponse {
        $application = Application::findOrFail($applicationId);

        Gate::authorize('view', $application);
        Gate::authorize('manageDocuments', $application);

        $batch = DocumentUploadBatch::query()
            ->where('application_id', $applicationId)
            ->where('created_by_user_id', $request->user()->id)
            ->findOrFail($batchId);

        $items = DB::table('document_upload_items')
            ->where('batch_id', $batch->id)
            ->get([
                'id',
                'status',
                'document_file_id',
                'error',
            ]);

        $registeredCount = $items->count();
        $expectedCount = (int) $batch->total_count;

        /*
         * Если количество элементов в БД отличается от заявленного
         * количества, пакет ещё нельзя считать завершённым.
         */
        $registrationIncomplete = $expectedCount <= 0
            || $registeredCount !== $expectedCount;

        $fileIds = $items
            ->pluck('document_file_id')
            ->filter(fn($id) => $id !== null)
            ->map(fn($id) => (int) $id)
            ->values();

        $files = $fileIds->isEmpty()
            ? collect()
            : DB::table('document_files')
                ->whereIn('id', $fileIds)
                ->whereNull('deleted_at')
                ->get([
                    'id',
                    'file_role',
                    'extension',
                    'archive_index_status',
                    'archive_import_status',
                    'archive_import_error',
                ])
                ->keyBy('id');

        $published = $items
            ->filter(function ($item) {
                return $item->document_file_id !== null
                    && $item->status === 'completed';
            })
            ->count();

        $uploadFailed = $items
            ->where('status', 'failed')
            ->count();

        $itemErrors = $items
            ->filter(function ($item) {
                return $item->error !== null
                    && trim((string) $item->error) !== '';
            })
            ->count();

        $uploadFinished = !$registrationIncomplete
            && $items->isNotEmpty()
            && $items->every(function ($item) {
                return in_array($item->status, [
                    'completed',
                    'failed',
                ], true);
            });

        /*
         * Учитываем только опубликованные архивы.
         * Роль archive также поддерживается для уже существующих записей.
         */
        $archiveFiles = $files->filter(function ($file) {
            return in_array(
                $file->file_role,
                ['original', 'archive'],
                true
            ) && in_array(
                strtolower((string) $file->extension),
                ['zip', 'rar', '7z', 'tar'],
                true
            );
        });

        $archiveProcessing = 0;
        $archiveFailed = 0;
        $archiveReady = 0;

        foreach ($archiveFiles as $file) {
            $indexStatus = strtolower(
                trim((string) $file->archive_index_status)
            );

            $importStatus = strtolower(
                trim((string) $file->archive_import_status)
            );

            $importError = trim(
                (string) $file->archive_import_error
            );

            /*
             * Ошибка может быть записана одновременно со статусом
             * completed, если часть элементов архива обработалась,
             * а часть завершилась ошибкой.
             */
            if (
                $indexStatus === 'failed'
                || $importStatus === 'failed'
                || $importError !== ''
            ) {
                $archiveFailed++;

                continue;
            }

            if (
                $indexStatus === 'ready'
                && in_array($importStatus, [
                    'completed',
                    'no_images',
                ], true)
            ) {
                $archiveReady++;

                continue;
            }

            /*
             * pending, queued, processing, assembling,
             * пустые значения и неизвестные состояния
             * считаем незавершённой обработкой.
             */
            $archiveProcessing++;
        }

        /*
         * Если все элементы пакета завершили передачу,
         * но какой-либо completed-элемент не имеет опубликованного
         * document_file_id, пакет остаётся в обработке.
         */
        $publicationProcessing = (
            $registrationIncomplete
            || !$uploadFinished
            || ($published + $uploadFailed) < $expectedCount
        );

        $isProcessing = $publicationProcessing
            || $archiveProcessing > 0;

        $hasErrors = $uploadFailed > 0
            || $itemErrors > 0
            || $archiveFailed > 0;

        if ($isProcessing) {
            if ($registrationIncomplete) {
                $phase = 'registration';
                $message =
                    'Сервер регистрирует состав пакета загрузки.';
            } elseif ($archiveProcessing > 0) {
                $phase = 'archive_import';
                $message =
                    'Обрабатываем архивы и готовим документы галереи.';
            } elseif ($published < $expectedCount) {
                $phase = 'publishing';
                $message =
                    'Сервер сохраняет загруженные документы.';
            } else {
                $phase = 'processing';
                $message =
                    'Сервер обрабатывает данные.';
            }

            $status = 'processing';
        } elseif ($hasErrors) {
            $phase = 'completed_with_errors';
            $status = 'completed_with_errors';
            $message =
                'Обработка завершена, но некоторые элементы '
                . 'обработать не удалось.';
        } else {
            $phase = 'completed';
            $status = 'completed';
            $message =
                'Обработка завершена. Данные обновлены.';
        }

        /*
         * Процент не является процентом байтов.
         * До завершения обработки не показываем 100%.
         */
        if (!$isProcessing) {
            $percent = 100;
        } elseif ($expectedCount > 0) {
            $completedItems = min(
                $expectedCount,
                $published + $uploadFailed
            );

            $publicationPercent = (
                $completedItems / $expectedCount
            ) * 80;

            $archivePercent = $archiveFiles->isEmpty()
                ? 0
                : (
                    $archiveReady / $archiveFiles->count()
                ) * 20;

            $percent = min(
                99,
                (int) round(
                    $publicationPercent + $archivePercent
                )
            );
        } else {
            $percent = 0;
        }

        return response()
            ->json([
                'data' => [
                    'batch_id' => (int) $batch->id,

                    'status' => $status,
                    'phase' => $phase,
                    'message' => $message,
                    'percent' => $percent,

                    'total_count' => $expectedCount,
                    'registered_count' => $registeredCount,
                    'published_count' => $published,
                    'upload_failed_count' => $uploadFailed,
                    'item_error_count' => $itemErrors,

                    'archive_count' => $archiveFiles->count(),
                    'archive_ready_count' => $archiveReady,
                    'archive_processing_count' =>
                        $archiveProcessing,
                    'archive_failed_count' => $archiveFailed,

                    'final' => !$isProcessing,
                    'has_errors' => $hasErrors,
                ],
            ])
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }
}