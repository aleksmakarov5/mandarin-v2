<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\Documents\BuildPhotoZip;
use App\Models\Application;
use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentDownloadController extends Controller
{
    public function prepare(
        Request $request,
        int $applicationId,
        int $documentId
    ): JsonResponse {
        $validated = $request->validate([
            'retry' => ['sometimes', 'boolean'],
        ]);

        $document = $this->resolveDocument(
            $applicationId,
            $documentId,
            $request->user()
        );

        $originals = DocumentFile::query()
            ->where('document_id', $document->id)
            ->where('is_current', true)
            ->where('processing_status', 'ready')
            ->whereIn('file_role', [
                'generated_docx',
                'generated_pdf',
                'original',
                'archive',
            ]);

        $hasPhotos = (clone $originals)
            ->where('file_role', 'original')
            ->where('mime_type', 'like', 'image/%')
            ->exists();

        /*
         * Любой документ с готовыми фотографиями — галерея,
         * независимо от категории и назначенного типа.
         */
        $isPhotoSet = $hasPhotos;

        if ($isPhotoSet) {
            $file = DocumentFile::query()
                ->where('document_id', $document->id)
                ->where('file_role', 'archive')
                ->where('is_current', true)
                ->where('processing_status', 'ready')
                ->latest('id')
                ->first();

            $current = $document->archive_status === 'ready'
                && $document->archive_revision !== null
                && (int) $document->archive_revision
                === (int) $document->content_revision
                && $file !== null;

            if (!$current) {
                $retry = (bool) ($validated['retry'] ?? false);

                if (
                    $document->archive_status === 'failed'
                    && !$retry
                ) {
                    return response()->json([
                        'message' =>
                            'Не удалось собрать архив. '
                            . 'Нажмите скачивание повторно.',
                    ], 422)->header(
                            'Cache-Control',
                            'private, no-store'
                        );
                }

                /*
                 * Повторный запуск разрешён через ShouldBeUnique
                 * в задаче BuildPhotoZip.
                 *
                 * Это также позволяет восстановить документ,
                 * если он остался в состоянии building после
                 * остановки worker.
                 */
                if (
                    $retry
                    || $document->archive_status !== 'building'
                ) {
                    $document->forceFill([
                        'archive_status' => 'pending',
                        'archive_error' => null,
                    ])->save();
                }

                BuildPhotoZip::dispatch($document->id)
                    ->onQueue('document-archives');

                return response()->json([
                    'data' => [
                        'status' => 'processing',
                    ],
                ], 202)->header(
                        'Cache-Control',
                        'private, no-store'
                    );
            }
        } else {
            /*
             * Печатные формы: скачиваем исходный DOCX.
             * PDF используется отдельно для просмотра и почты.
             */
            $file = DocumentFile::query()
                ->where('document_id', $document->id)
                ->where('is_current', true)
                ->where('processing_status', 'ready')
                ->where('file_role', 'generated_docx')
                ->where('extension', 'docx')
                ->orderByDesc('id')
                ->first();

            if ($file === null) {
                /*
                 * Обычные загруженные файлы.
                 *
                 * generated_pdf и preview_pdf не включаем:
                 * производное представление не заменяет исходник.
                 * Загруженный пользователем PDF с ролью original
                 * по-прежнему скачивается как PDF.
                 */
                $files = DocumentFile::query()
                    ->where('document_id', $document->id)
                    ->where('is_current', true)
                    ->where('processing_status', 'ready')
                    ->whereIn('file_role', [
                        'original',
                        'archive',
                    ])
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->limit(2)
                    ->get();

                abort_if(
                    $files->isEmpty(),
                    404,
                    'Исходный файл для скачивания отсутствует.'
                );

                abort_if(
                    $files->count() > 1,
                    409,
                    'В документе несколько исходных файлов. '
                    . 'Выберите нужный файл в окне просмотра.'
                );

                $file = $files->first();
            }
        }

        $url = URL::temporarySignedRoute(
            'api.documents.download.content',
            now()->addMinutes(5),
            [
                'applicationId' => $applicationId,
                'documentId' => $documentId,
                'fileId' => $file->id,
                'download_user' => $request->user()->id,
            ],
            absolute: false
        );

        return response()->json([
            'data' => [
                'status' => 'ready',
                'url' => $url,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function content(
        Request $request,
        int $applicationId,
        int $documentId,
        int $fileId
    ): StreamedResponse {
        abort_unless(
            $request->hasValidRelativeSignature(),
            403,
            'Ссылка скачивания недействительна или истекла.'
        );

        $userId = filter_var(
            $request->query('download_user'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        abort_unless($userId !== false, 403);

        $document = $this->resolveDocument(
            $applicationId,
            $documentId,
            User::findOrFail($userId)
        );

        $file = DocumentFile::query()
            ->where('document_id', $document->id)
            ->where('is_current', true)
            ->where('processing_status', 'ready')
            ->whereIn('file_role', [
                'original',
                'generated_docx',
                'generated_pdf',
                'archive',
            ])
            ->findOrFail($fileId);

        if ($file->file_role === 'archive') {
            abort_unless(
                $document->archive_status === 'ready'
                && $document->archive_revision !== null
                && (int) $document->archive_revision
                === (int) $document->content_revision,
                409,
                'Архив устарел. Запросите скачивание повторно.'
            );
        }

        $disk = Storage::disk($file->storage_disk);

        abort_unless(
            $disk->exists($file->storage_path),
            404,
            'Файл отсутствует в хранилище.'
        );

        $extension = strtolower((string) $file->extension);

        $title = trim((string) $document->title);

        if ($title === '') {
            $title = 'document-' . $document->id;
        }

        $name = \App\Services\PrintForms\PrintFormDocumentName::fileName(
            $title,
            $extension
        );

        $disposition = HeaderUtils::makeDisposition(
            'attachment',
            $name,
            'document-' . $document->id . '.' . $extension
        );

        $stream = $disk->readStream($file->storage_path);

        abort_unless(is_resource($stream), 404);

        return response()->stream(
            function () use ($stream): void {
                try {
                    fpassthru($stream);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            },
            200,
            [
                'Content-Type' => 'application/octet-stream',
                'Content-Disposition' => $disposition,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
                'Referrer-Policy' => 'no-referrer',
            ]
        );
    }

    private function resolveDocument(
        int $applicationId,
        int $documentId,
        User $user
    ): Document {
        $application = Application::findOrFail($applicationId);

        Gate::forUser($user)->authorize('view', $application);
        Gate::forUser($user)->authorize(
            'viewDocuments',
            $application
        );

        return Document::query()
            ->where('application_id', $applicationId)
            ->where('is_archived', false)
            ->where('lifecycle_status', '!=', 'deleted')
            ->with('type')
            ->findOrFail($documentId);
    }
}