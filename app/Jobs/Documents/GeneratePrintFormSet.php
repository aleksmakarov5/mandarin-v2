<?php

namespace App\Jobs\Documents;

use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\DocumentType;
use App\Models\PrintFormGeneration;
use App\Services\PrintForms\DocxFormPreviewGenerator;
use App\Services\PrintForms\PrintFormDocumentName;
use App\Services\PrintForms\PznPartsReportXlsxGenerator;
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

class GeneratePrintFormSet implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 900;

    public function __construct(public int $generationId) {}

    public function handle(
        DocxFormPreviewGenerator $generator,
        PznPartsReportXlsxGenerator $xlsxGenerator
    ): void {
        $claimed = PrintFormGeneration::query()->whereKey($this->generationId)
            ->where('status', 'pending')->update([
                'status' => 'processing', 'started_at' => now(), 'error' => null,
            ]);
        if ($claimed !== 1) {
            return;
        }
        $generation = PrintFormGeneration::findOrFail($this->generationId);
        $generated = [];
        $temporaryPaths = [];
        $storedPaths = [];
        $diskName = null;

        try {
            $payload = $generation->payload ?? [];
            $forms = $payload['forms'] ?? null;
            $codes = $generation->form_codes;
            $legalId = (int) ($payload['legal_entity_id'] ?? 0);
            if (!is_array($forms) || $forms === [] || !is_array($codes)
                || $codes === [] || $legalId <= 0 || count($codes) !== count(array_unique($codes))) {
                throw new RuntimeException('Некорректный состав операции печатных форм.');
            }
            if (array_diff($codes, array_keys($forms)) !== []
                || array_diff(array_keys($forms), $codes) !== []) {
                throw new RuntimeException('Список форм не совпадает с зафиксированными контекстами.');
            }
            $diskName = config('documents.disk');
            if (!is_string($diskName) || trim($diskName) === '') {
                throw new RuntimeException('Не настроен закрытый диск документов documents.disk.');
            }
            $disk = Storage::disk($diskName);
            $date = $generation->document_date->format('Y-m-d');

            // Сначала создаём ВСЕ файлы. В documents ещё нет частичного комплекта.
            foreach ($codes as $code) {
                $context = $forms[$code] ?? null;
                if (!is_array($context)) {
                    throw new RuntimeException("Отсутствует контекст {$code}.");
                }
                if ($code === 'pzn_parts_report') {
                    if (!in_array('pzn', $codes, true)) {
                        throw new RuntimeException('Excel-приложение нельзя создать без ПЗН.');
                    }
                    $extension = 'xlsx';
                    $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
                    $role = 'generated_xlsx';
                    $title = trim((string) ($context['title'] ?? ''));
                    if ($title === '' || mb_strlen($title) > 240) {
                        throw new RuntimeException('Некорректное название Excel-приложения.');
                    }
                    $path = $xlsxGenerator->generate($context);
                } else {
                    if (($context['format'] ?? 'docx') !== 'docx') {
                        throw new RuntimeException("Недопустимый формат формы {$code}.");
                    }
                    $extension = 'docx';
                    $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
                    $role = 'generated_docx';
                    $title = PrintFormDocumentName::title($code, $context, $date);
                    $path = $generator->generate(
                        context: $context,
                        formCode: $code,
                        legalEntityId: $legalId,
                        withFacsimile: (bool) $generation->with_facsimile,
                        withLogo: (bool) ($payload['with_logo'] ?? false)
                    );
                }
                $temporaryPaths[] = $path;
                clearstatcache(true, $path);
                $size = is_file($path) ? filesize($path) : false;
                $hash = $size !== false ? hash_file('sha256', $path) : false;
                if ($size === false || $size <= 0 || !is_string($hash)) {
                    throw new RuntimeException("Не создан файл формы {$code}.");
                }
                $generated[$code] = [
                    'path' => $path, 'title' => $title, 'sha256' => $hash,
                    'size' => $size, 'extension' => $extension,
                    'mime_type' => $mime, 'file_role' => $role,
                ];
            }

            DB::transaction(function () use ($generation, $generated, $codes, $disk, $diskName, &$storedPaths): void {
                $types = DocumentType::query()
                    ->whereIn('code', array_map(fn (string $code): string => 'generated_' . $code, $codes))
                    ->get()->keyBy('code');
                $documents = [];
                foreach ($generated as $code => $item) {
                    $type = $types->get('generated_' . $code);
                    if (!$type || !(bool) $type->is_active) {
                        throw new RuntimeException("Нет активного типа документа generated_{$code}.");
                    }
                    $document = Document::create([
                        'application_id' => $generation->application_id,
                        'document_type_id' => $type->id,
                        'title' => $item['title'], 'source_type' => 'print_form',
                        'lifecycle_status' => 'active', 'visibility_scope' => 'internal',
                        'is_archived' => false,
                        'created_by_user_id' => $generation->created_by_user_id,
                        'updated_by_user_id' => $generation->created_by_user_id,
                        'document_date' => $generation->document_date,
                    ]);
                    $target = sprintf('applications/%d/documents/%d/%s-%s.%s',
                        $generation->application_id, $document->id, $code, Str::uuid(), $item['extension']);
                    // Регистрируем до put: при частичной ошибке записи путь тоже очищается.
                    $storedPaths[] = $target;
                    $stream = fopen($item['path'], 'rb');
                    if ($stream === false) {
                        throw new RuntimeException("Не удалось открыть {$code}.");
                    }
                    try {
                        $stored = $disk->put($target, $stream, ['visibility' => 'private']);
                    } finally {
                        fclose($stream);
                    }
                    if (!$stored || !$disk->exists($target) || $disk->size($target) !== $item['size']) {
                        throw new RuntimeException("Не удалось сохранить {$code} в закрытом хранилище.");
                    }
                    $file = DocumentFile::create([
                        'document_id' => $document->id, 'file_role' => $item['file_role'],
                        'original_name' => PrintFormDocumentName::fileName($item['title'], $item['extension']),
                        'stored_name' => basename($target), 'storage_disk' => $diskName,
                        'storage_path' => $target, 'extension' => $item['extension'],
                        'mime_type' => $item['mime_type'], 'file_size' => $item['size'],
                        'sha256' => $item['sha256'], 'processing_status' => 'ready',
                        'is_current' => true, 'is_inline' => false,
                        'uploaded_by_user_id' => $generation->created_by_user_id,
                    ]);
                    $documents[] = [
                        'document_id' => (int) $document->id, 'file_id' => (int) $file->id,
                        'form_code' => $code, 'extension' => $item['extension'],
                        'download_url' => $item['extension'] === 'xlsx'
                            ? '/api/applications/' . $generation->application_id . '/documents/' . $document->id . '/generated-spreadsheet'
                            : null,
                    ];
                }
                $generation->forceFill([
                    'status' => 'completed', 'result' => ['documents' => $documents],
                    'finished_at' => now(), 'error' => null,
                ])->save();
            });
        } catch (Throwable $error) {
            if (!PrintFormGeneration::query()->whereKey($this->generationId)->where('status', 'completed')->exists()) {
                $generation->forceFill([
                    'status' => 'failed', 'error' => $this->safeError($error->getMessage()),
                    'finished_at' => now(),
                ])->save();
                throw $error;
            }
            report($error);
        } finally {
            foreach ($temporaryPaths as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
            if (!PrintFormGeneration::query()->whereKey($this->generationId)->where('status', 'completed')->exists()) {
                foreach ($storedPaths as $path) {
                    try {
                        if (is_string($diskName)) {
                            Storage::disk($diskName)->delete($path);
                        }
                    } catch (Throwable $cleanupError) {
                        Log::warning('Не удалось очистить файл печатной формы.', [
                            'path' => $path, 'error' => $cleanupError->getMessage(),
                        ]);
                    }
                }
            }
        }

        // Только после публикации. Сбой очереди PDF не откатывает оригиналы.
        $generation->refresh();
        if ($generation->status === 'completed') {
            foreach (($generation->result['documents'] ?? []) as $item) {
                if (($item['extension'] ?? 'docx') !== 'docx') {
                    continue; // XLSX пока только скачивается; не предполагаем поддержку в PDF-конвертере.
                }
                try {
                    BuildOfficePreview::dispatch((int) $item['file_id'])->onQueue('document-previews');
                } catch (Throwable $previewError) {
                    report($previewError);
                }
            }
        }
    }

    public function failed(?Throwable $error): void
    {
        PrintFormGeneration::query()->whereKey($this->generationId)
            ->where('status', '!=', 'completed')->update([
                'status' => 'failed',
                'error' => $this->safeError($error?->getMessage() ?: 'Ошибка генерации печатных форм.'),
                'finished_at' => now(),
            ]);
    }

    private function safeError(string $message): string
    {
        // Не отдаём пользователю трассировки; подробности записывает обработчик исключений.
        $message = preg_replace('/[^\P{C}\n\t]+/u', '', $message);
        return mb_substr(trim($message ?: 'Ошибка генерации печатных форм.'), 0, 1000);
    }
}
