<?php
namespace App\Modules\Defectation;
use App\Models\Application;
use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Services\PrintForms\DocxFormPreviewGenerator;
use RuntimeException;
use Throwable;
class GenerateAct implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $timeout = 300;
    public int $tries = 1;
    public int $uniqueFor = 600;
    public function __construct(public int $runId)
    {
    }
    public function uniqueId(): string
    {
        return 'defectation-act:' . $this->runId;
    }
    public function handle(Access $access, SheetService $sheets, ActService $acts): void
    {
        $run = ActRun::findOrFail($this->runId);

        if ($run->status === 'completed') {
            return;
        }

        $path = null;
        $stored = null;
        $registered = false;
        $disk = null;

        try {
            $diskName = config('defectation.document_disk');

            if (
                !is_string($diskName)
                || trim($diskName) === ''
                || !is_array(
                    config('filesystems.disks.' . $diskName)
                )
            ) {
                throw new RuntimeException(
                    'Не настроен диск хранения АСП: '
                    . 'defectation.document_disk.'
                );
            }

            /*
             * Один и тот же диск используется для записи,
             * проверки размера, регистрации и очистки.
             */
            $disk = Storage::disk($diskName);
            $user = User::findOrFail($run->requested_by_user_id);
            $app = Application::findOrFail($run->application_id);
            $access->generate($user, $app);
            $sheets->find($user, $app, $run->defectation_sheet_id);
            $snap = $run->snapshot;
            $acts->documentType();
            $template = $snap['context']['template'];
            $actual = hash_file('sha256', Storage::disk($template['disk'])->path($template['path']));
            if (!$actual || !hash_equals($snap['template_sha256'], $actual))
                throw new RuntimeException('Шаблон изменён после регистрации операции. Создайте новую операцию.');
            $run->update(['status' => 'processing', 'error' => null]);
            $path = app(DocxFormPreviewGenerator::class)->generate(
                context: $snap['context'],
                formCode: 'hda',
                legalEntityId: $snap['legal_entity_id'],
                withFacsimile: $snap['with_facsimile'],
                withLogo: $snap['with_logo']
            );
            clearstatcache(true, $path);
            $size = filesize($path);
            $sha = hash_file('sha256', $path);
            if (!$size || !$sha)
                throw new RuntimeException('Генератор не создал DOCX.');
            $stored = 'applications/' . $app->id . '/documents/defectation/' . Str::uuid() . '.docx';
            $stream = fopen($path, 'rb');
            if (!$stream)
                throw new RuntimeException('Не удалось открыть созданный DOCX.');
            try {
                $ok = $disk->put($stored, $stream, ['visibility' => 'private']);
            } finally {
                fclose($stream);
            }
            if (!$ok || (int) $disk->size($stored) !== $size)
                throw new RuntimeException('Не удалось сохранить АСП.');
            DB::transaction(function () use ($run, $snap, $user, $app, $access, $diskName, $stored, $size, $sha, &$registered) {
                $locked = ActRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === 'completed')
                    return;
                Sheet::whereKey($run->defectation_sheet_id)->lockForUpdate()->firstOrFail();
                $access->generate($user, $app);
                $gallery = Document::where('application_id', $app->id)->findOrFail($snap['gallery_document_id']);
                $access->document($user, $gallery);
                $attrs = config('defectation.publication_defaults', []);
                foreach (config('defectation.inherit_document_columns', []) as $column)
                    if (array_key_exists($column, $gallery->getAttributes()))
                        $attrs[$column] = $gallery->getRawOriginal($column);
                $attrs = array_merge($attrs, [
                    'application_id' => $app->id,
                    'document_type_id' => $snap['document_type_id'],
                    'title' => $snap['title'],
                    'document_date' => $run->document_date->format('Y-m-d'),
                    'created_by_user_id' => $user->id,
                    'updated_by_user_id' => $user->id,
                    'is_archived' => false,
                    'lifecycle_status' => 'active'
                ]);
                $attrs = array_intersect_key($attrs, array_flip(Schema::getColumnListing('documents')));
                $doc = new Document;
                $doc->forceFill($attrs);
                $doc->save();
                // Запрещаем публикацию с расширением видимости относительно действующих policy.
                $access->document($user, $doc);
                $file = new DocumentFile;
                $file->forceFill([
                    'document_id' => $doc->id,
                    'file_role' => 'generated_docx',
                    'original_name' => str_replace(['/', '\\', "\r", "\n"], '_', $snap['title']) . '.docx',
                    'stored_name' => basename($stored),
                    'storage_disk' => $diskName,
                    'storage_path' => $stored,
                    'extension' => 'docx',
                    'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'file_size' => $size,
                    'sha256' => $sha,
                    'processing_status' => 'ready',
                    'is_current' => true,
                    'is_inline' => false
                ]);
                $file->save();
                $locked->update(['status' => 'completed', 'error' => null, 'document_id' => $doc->id, 'document_file_id' => $file->id]);
                $registered = true;
            });
        } catch (Throwable $e) {
            ActRun::whereKey($this->runId)->where('status', '!=', 'completed')->update(['status' => 'failed', 'error' => 'Не удалось создать АСП. Проверьте журнал Laravel; операция №' . $this->runId . '.']);
            throw $e;
        } finally {
            if ($path && is_file($path)) {
                @unlink($path);
            }

            if ($stored && !$registered && $disk !== null) {
                try {
                    $deleted = $disk->delete($stored);

                    if (!$deleted) {
                        report(new RuntimeException(
                            'Не удалось удалить непривязанный файл АСП: '
                            . $stored
                        ));
                    }
                } catch (Throwable $cleanupError) {
                    report($cleanupError);
                }
            }
        }
    }
    public function failed(?Throwable $e): void
    {
        ActRun::whereKey($this->runId)->where('status', '!=', 'completed')->update(['status' => 'failed', 'error' => 'Обработка АСП прервана. Проверьте журнал; операция №' . $this->runId . '.']);
    }
}
