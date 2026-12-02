<?php

namespace App\Jobs\Documents;

use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\DocumentType;
use App\Models\PrintFormGeneration;
use App\Services\PrintForms\DocxFormPreviewGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use App\Jobs\Documents\BuildOfficePreview;
use App\Services\PrintForms\PrintFormDocumentName;

class GeneratePrintFormSet implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;
    public int $timeout = 900;

    public function __construct(
        public int $generationId
    ) {
    }

    public function handle(
        DocxFormPreviewGenerator $generator
    ): void {
        /*
         * Повтор одного POST может поставить вторую задачу.
         * Только одна задача должна захватить pending-операцию.
         */
        $claimed = PrintFormGeneration::query()
            ->whereKey($this->generationId)
            ->where('status', 'pending')
            ->update([
                'status' => 'processing',
                'started_at' => now(),
                'error' => null,
            ]);

        if ($claimed !== 1) {
            return;
        }

        $generation = PrintFormGeneration::findOrFail(
            $this->generationId
        );

        $payload = $generation->payload ?? [];

        $withLogo = (bool) (
            $payload['with_logo'] ?? false
        );

        $forms = $payload['forms'] ?? [];
        $legalEntityId = (int) (
            $payload['legal_entity_id'] ?? 0
        );

        if (
            !is_array($forms)
            || $forms === []
            || $legalEntityId <= 0
        ) {
            throw new RuntimeException(
                'В операции отсутствует контекст печатных форм.'
            );
        }

        $generated = [];
        $storedPaths = [];

        try {
            /*
             * Сначала создаём все DOCX во временных файлах.
             * Если одна форма не создастся, документы дела
             * ещё не будут опубликованы частично.
             */
            foreach ($generation->form_codes as $formCode) {
                $context = $forms[$formCode] ?? null;

                if (!is_array($context)) {
                    throw new RuntimeException(
                        "Контекст формы {$formCode} отсутствует."
                    );
                }
                $title = PrintFormDocumentName::title(
                    $formCode,
                    $context,
                    $generation->document_date->format('Y-m-d')
                );

                $path = $generator->generate(
                    context: $context,
                    formCode: $formCode,
                    legalEntityId: $legalEntityId,
                    withFacsimile: (bool) $generation->with_facsimile,
                    withLogo: $withLogo
                );

                if (
                    !is_file($path)
                    || filesize($path) === false
                    || filesize($path) <= 0
                ) {
                    throw new RuntimeException(
                        "Форма {$formCode} не создала DOCX."
                    );
                }

                $generated[$formCode] = [
                    'path' => $path,
                    'title' => $title,
                    'sha256' => hash_file('sha256', $path),
                    'size' => filesize($path),
                ];
            }

            $result = DB::transaction(function () use ($generation, $generated, &$storedPaths): array {
                $types = DocumentType::query()
                    ->whereIn(
                        'code',
                        array_map(
                            fn(string $code): string =>
                                'generated_' . $code,
                            $generation->form_codes
                        )
                    )
                    ->get()
                    ->keyBy('code');

                $documents = [];

                foreach ($generation->form_codes as $formCode) {
                    $typeCode = 'generated_' . $formCode;
                    $type = $types->get($typeCode);

                    if (!$type) {
                        throw new RuntimeException(
                            "Не найден тип документа {$typeCode}."
                        );
                    }

                    $title = $generated[$formCode]['title'];

                    $document = Document::create([
                        'application_id' => $generation->application_id,
                        'document_type_id' => $type->id,
                        'title' => $title,

                        'source_type' => 'print_form',
                        'lifecycle_status' => 'active',
                        'visibility_scope' => 'internal',

                        'is_archived' => false,
                        'created_by_user_id' =>
                            $generation->created_by_user_id,
                        'updated_by_user_id' =>
                            $generation->created_by_user_id,
                        'document_date' =>
                            $generation->document_date,
                    ]);

                    $targetPath = sprintf(
                        'applications/%d/documents/%d/%s-%s.docx',
                        $generation->application_id,
                        $document->id,
                        $formCode,
                        Str::uuid()
                    );

                    $stream = fopen(
                        $generated[$formCode]['path'],
                        'rb'
                    );

                    if ($stream === false) {
                        throw new RuntimeException(
                            "Не удалось открыть DOCX {$formCode}."
                        );
                    }

                    try {
                        $stored = Storage::disk(
                            config('documents.disk')
                        )->put(
                                $targetPath,
                                $stream,
                                ['visibility' => 'private']
                            );
                    } finally {
                        fclose($stream);
                    }

                    if (!$stored) {
                        throw new RuntimeException(
                            "Не удалось сохранить DOCX {$formCode}."
                        );
                    }

                    $storedPaths[] = $targetPath;

                    $file = DocumentFile::create([
                        'document_id' => $document->id,
                        'file_role' => 'generated_docx',
                        'original_name' => PrintFormDocumentName::fileName(
                            $title,
                            'docx'
                        ),
                        'stored_name' => basename($targetPath),
                        'storage_disk' =>
                            config('documents.disk'),
                        'storage_path' => $targetPath,
                        'extension' => 'docx',
                        'mime_type' =>
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'file_size' =>
                            (int) $generated[$formCode]['size'],
                        'sha256' =>
                            $generated[$formCode]['sha256'],
                        'processing_status' => 'ready',
                        'is_current' => true,
                        'is_inline' => false,
                        'uploaded_by_user_id' =>
                            $generation->created_by_user_id,
                    ]);

                    $documents[] = [
                        'document_id' => (int) $document->id,
                        'file_id' => (int) $file->id,
                        'form_code' => $formCode,
                    ];

                    /*
                     * PDF-превью готовится отдельной задачей.
                     */
                    BuildOfficePreview::dispatch($file->id)
                        ->onQueue('document-previews')
                        ->afterCommit();
                }

                $generation->forceFill([
                    'status' => 'completed',
                    'result' => [
                        'documents' => $documents,
                    ],
                    'finished_at' => now(),
                ])->save();

                return $documents;
            });
        } catch (Throwable $error) {
            if (
                PrintFormGeneration::query()
                    ->whereKey($this->generationId)
                    ->where('status', 'completed')
                    ->exists()
            ) {
                $generation->refresh();

                report($error);

                /*
                 * Документы опубликованы.
                 * PDF при необходимости подготовит существующий
                 * обработчик просмотра при первом открытии.
                 */
                return;
            }
            $generation->forceFill([
                'status' => 'failed',
                'error' => $this->safeError(
                    $error->getMessage()
                ),
                'finished_at' => now(),
            ])->save();

            throw $error;
        } finally {
            foreach ($generated as $item) {
                if (
                    isset($item['path'])
                    && is_file($item['path'])
                ) {
                    @unlink($item['path']);
                }
            }

            /*
             * Если публикация прервалась после записи файла,
             * убираем его из закрытого хранилища.
             */
            if (
                !PrintFormGeneration::query()
                    ->whereKey($this->generationId)
                    ->where('status', 'completed')
                    ->exists()
            ) {
                foreach ($storedPaths as $path) {
                    try {
                        Storage::disk(
                            config('documents.disk')
                        )->delete($path);
                    } catch (Throwable $cleanupError) {
                        Log::warning(
                            'Не удалось удалить файл печатной формы.',
                            [
                                'path' => $path,
                                'error' =>
                                    $cleanupError->getMessage(),
                            ]
                        );
                    }
                }
            }
        }
    }

    public function failed(?Throwable $error): void
    {
        PrintFormGeneration::query()
            ->whereKey($this->generationId)
            ->where('status', '!=', 'completed')
            ->update([
                'status' => 'failed',
                'error' => $this->safeError(
                    $error?->getMessage()
                    ?: 'Ошибка генерации печатных форм.'
                ),
                'finished_at' => now(),
            ]);
    }

    private function safeError(string $message): string
    {
        $message = preg_replace(
            '/[^\P{C}\n\t]+/u',
            '',
            $message
        );

        return mb_substr(
            trim($message ?: 'Ошибка генерации печатных форм.'),
            0,
            1000
        );
    }
}