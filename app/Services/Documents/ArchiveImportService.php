<?php

namespace App\Services\Documents;

use App\Models\ArchiveEntry;
use App\Models\Document;
use App\Models\DocumentFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ArchiveImportService
{
    public function __construct(
        private ArchiveEntryExtractionService $extractor,
        private PhotoNormalizationService $photos
    ) {
    }

    public function import(DocumentFile $archive): void
    {
        $archive->refresh();

        if ($archive->archive_index_status !== 'ready') {
            throw new RuntimeException(
                'Архив ещё не проиндексирован.'
            );
        }

        $archive->forceFill([
            'archive_import_status' => 'processing',
            'archive_import_error' => null,
        ])->save();

        $temporaryArchive = null;

        try {
            $temporaryArchive = $this->copyArchiveToTemporary(
                $archive
            );

            /*
             * imported тоже читаем:
             * после повторного запуска нужно учитывать
             * ранее опубликованные результаты.
             *
             * import_failed разрешаем попробовать снова.
             */
            $entries = ArchiveEntry::query()
                ->where('archive_file_id', $archive->id)
                ->where('entry_type', 'file')
                ->where('is_safe', true)
                ->whereIn('status', [
                    'indexed',
                    'import_failed',
                    'imported',
                ])
                ->orderBy('id')
                ->get();

            $otherEntryIds = [];

            /*
             * ПРОХОД 1.
             *
             * Публикуем только изображения.
             * Остальные элементы запоминаем, но пока
             * не создаём для них документы.
             */
            foreach ($entries as $entry) {
                $temporaryEntry = null;

                try {
                    $importKey = $this->importKey(
                        $archive,
                        $entry
                    );

                    /*
                     * Учитываем soft-deleted записи.
                     * Удалённый пользователем файл не должен
                     * восстановиться при повторном импорте.
                     */
                    $existing = DocumentFile::withTrashed()
                        ->where('archive_import_key', $importKey)
                        ->first();

                    if ($existing !== null) {
                        $entry->forceFill([
                            'status' => 'imported',
                            'error' => null,
                        ])->save();

                        continue;
                    }

                    $temporaryEntry = $this->extractor->extract(
                        $temporaryArchive,
                        $entry
                    );

                    $mime = (new \finfo(FILEINFO_MIME_TYPE))
                        ->file($temporaryEntry);

                    if (!is_string($mime) || $mime === '') {
                        throw new RuntimeException(
                            'Не удалось определить MIME файла.'
                        );
                    }

                    if (!$this->isSupportedImage($mime)) {
                        /*
                         * Неподдерживаемое изображение нельзя
                         * незаметно выдать за обычный документ.
                         */
                        if (str_starts_with($mime, 'image/')) {
                            throw new RuntimeException(
                                'Формат изображения пока не поддерживается: '
                                . $mime
                            );
                        }

                        $otherEntryIds[] = (int) $entry->id;

                        /*
                         * Файл ещё не опубликован.
                         * В том числе убираем устаревший imported,
                         * если соответствующей записи больше нет.
                         */
                        $entry->forceFill([
                            'status' => 'indexed',
                            'error' => null,
                        ])->save();

                        continue;
                    }

                    $this->importImage(
                        $archive,
                        $entry,
                        $temporaryEntry,
                        $mime,
                        $importKey
                    );

                    /*
                     * importImage() возвращает void.
                     * Поэтому проверяем фактическую регистрацию,
                     * а не считаем отсутствие исключения успехом.
                     */
                    $published = DocumentFile::withTrashed()
                        ->where('archive_import_key', $importKey)
                        ->where('source_archive_file_id', $archive->id)
                        ->where('file_role', 'original')
                        ->where('processing_status', 'ready')
                        ->where('mime_type', 'like', 'image/%')
                        ->exists();

                    if (!$published) {
                        throw new RuntimeException(
                            'Изображение не было зарегистрировано.'
                        );
                    }

                    $entry->forceFill([
                        'status' => 'imported',
                        'error' => null,
                    ])->save();
                } catch (Throwable $error) {
                    Log::warning(
                        'Не удалось обработать элемент архива.',
                        [
                            'archive_file_id' => $archive->id,
                            'archive_entry_id' => $entry->id,
                            'error' => $error->getMessage(),
                        ]
                    );

                    $entry->forceFill([
                        'status' => 'import_failed',
                        'error' => $this->safeError(
                            $error->getMessage()
                        ),
                    ])->save();
                } finally {
                    if ($temporaryEntry !== null) {
                        @unlink($temporaryEntry);
                    }
                }
            }

            /*
             * Считаем все ранее опубликованные фото,
             * а не только добавленные текущим запуском.
             *
             * Soft-deleted учитываются для истории:
             * архив содержал фотографии, но пользователь
             * мог позднее удалить их из галереи.
             */
            $hasImportedPhotos = DocumentFile::withTrashed()
                ->where('source_archive_file_id', $archive->id)
                ->where('file_role', 'original')
                ->where('processing_status', 'ready')
                ->where('mime_type', 'like', 'image/%')
                ->exists();

            /*
             * ПРОХОД 2.
             *
             * Остальные файлы публикуем только после
             * подтверждённого импорта фотографий.
             */
            if ($otherEntryIds !== []) {
                $otherEntries = ArchiveEntry::query()
                    ->where('archive_file_id', $archive->id)
                    ->where('entry_type', 'file')
                    ->where('is_safe', true)
                    ->whereIn('id', $otherEntryIds)
                    ->orderBy('id')
                    ->get();

                foreach ($otherEntries as $entry) {
                    $temporaryEntry = null;

                    try {
                        $importKey = $this->importKey(
                            $archive,
                            $entry
                        );

                        $existing = DocumentFile::withTrashed()
                            ->where('archive_import_key', $importKey)
                            ->exists();

                        if (!$existing) {
                            /*
                             * Извлекаем повторно, чтобы не хранить
                             * все файлы архива одновременно
                             * во временном каталоге.
                             */
                            $temporaryEntry = $this->extractor->extract(
                                $temporaryArchive,
                                $entry
                            );

                            $mime = (new \finfo(FILEINFO_MIME_TYPE))
                                ->file($temporaryEntry);

                            if (!is_string($mime) || $mime === '') {
                                throw new RuntimeException(
                                    'Не удалось определить MIME файла.'
                                );
                            }

                            if (str_starts_with($mime, 'image/')) {
                                throw new RuntimeException(
                                    'Изображение попало в обработку '
                                    . 'обычных документов.'
                                );
                            }

                            $this->importOtherFile(
                                $archive,
                                $entry,
                                $temporaryEntry,
                                $mime,
                                $importKey
                            );

                            $published = DocumentFile::withTrashed()
                                ->where('archive_import_key', $importKey)
                                ->exists();

                            if (!$published) {
                                throw new RuntimeException(
                                    'Извлечённый файл не был зарегистрирован.'
                                );
                            }
                        }

                        $entry->forceFill([
                            'status' => 'imported',
                            'error' => null,
                        ])->save();
                    } catch (Throwable $error) {
                        Log::warning(
                            'Не удалось опубликовать документ из архива.',
                            [
                                'archive_file_id' => $archive->id,
                                'archive_entry_id' => $entry->id,
                                'error' => $error->getMessage(),
                            ]
                        );

                        $entry->forceFill([
                            'status' => 'import_failed',
                            'error' => $this->safeError(
                                $error->getMessage()
                            ),
                        ])->save();
                    } finally {
                        if ($temporaryEntry !== null) {
                            @unlink($temporaryEntry);
                        }
                    }
                }
            }

            $failedCount = ArchiveEntry::query()
                ->where('archive_file_id', $archive->id)
                ->where('status', 'import_failed')
                ->count();

            /*
             * Сохраняем существующий набор состояний.
             *
             * completed — фотографии публиковались;
             * no_images — фотографий нет и ошибок нет;
             * failed — фотографии не опубликованы,
             *          при этом есть ошибки обработки.
             */
            $status = $hasImportedPhotos
                ? 'completed'
                : ($failedCount > 0 ? 'failed' : 'no_images');

            $archive->forceFill([
                'archive_import_status' => $status,
                'archive_imported_at' => now(),
                'archive_import_error' => $failedCount > 0
                    ? "Не обработано элементов: {$failedCount}."
                    : null,
            ])->save();
        } catch (Throwable $error) {
            $archive->forceFill([
                'archive_import_status' => 'failed',
                'archive_import_error' => $this->safeError(
                    $error->getMessage()
                ),
            ])->save();

            throw $error;
        } finally {
            if ($temporaryArchive !== null) {
                @unlink($temporaryArchive);
            }
        }
    }

    private function importImage(
        DocumentFile $archive,
        ArchiveEntry $entry,
        string $temporaryPath,
        string $mime,
        string $importKey
    ): void {
        $normalized = $this->photos->normalize(
            $temporaryPath,
            $mime
        );

        $diskName = $archive->storage_disk;
        $applicationId = $archive->document->application_id;

        $mainPath = sprintf(
            'applications/%d/documents/sources/%s.jpg',
            $applicationId,
            Str::uuid()
        );

        $thumbnailPath = sprintf(
            'applications/%d/documents/thumbnails/%s.jpg',
            $applicationId,
            Str::uuid()
        );

        $storedPaths = [];

        try {
            $this->storeResult(
                $diskName,
                $mainPath,
                $normalized['main']['stream'],
                $normalized['main']['size']
            );

            $storedPaths[] = $mainPath;

            $this->storeResult(
                $diskName,
                $thumbnailPath,
                $normalized['thumbnail']['stream'],
                $normalized['thumbnail']['size']
            );

            $storedPaths[] = $thumbnailPath;

            $registered = DB::transaction(function () use ($archive, $entry, $importKey, $diskName, $mainPath, $thumbnailPath, $normalized): bool {
                $document = Document::query()
                    ->lockForUpdate()
                    ->findOrFail($archive->document_id);

                if (
                    $document->is_archived
                    || $document->lifecycle_status === 'deleted'
                ) {
                    return false;
                }

                /*
                 * Повторная проверка уже под блокировкой.
                 */
                $exists = DocumentFile::withTrashed()
                    ->where('archive_import_key', $importKey)
                    ->exists();

                if ($exists) {
                    return false;
                }

                $lastPosition = DocumentFile::query()
                    ->where('document_id', $document->id)
                    ->where('file_role', 'original')
                    ->where('is_current', true)
                    ->where('mime_type', 'like', 'image/%')
                    ->max('sort_order');

                $sortOrder = $lastPosition === null
                    ? 1
                    : (int) $lastPosition + 1;

                $originalName = pathinfo(
                    $entry->entry_path,
                    PATHINFO_FILENAME
                ) . '.jpg';

                $photo = DocumentFile::create([
                    'document_id' => $document->id,

                    'source_archive_file_id' => $archive->id,
                    'source_archive_entry_id' => $entry->id,
                    'archive_import_key' => $importKey,

                    'file_role' => 'original',
                    'original_name' => $originalName,
                    'stored_name' => basename($mainPath),

                    'storage_disk' => $diskName,
                    'storage_path' => $mainPath,

                    'extension' => 'jpg',
                    'mime_type' => 'image/jpeg',
                    'file_size' => $normalized['main']['size'],
                    'sha256' => $normalized['main']['sha256'],

                    'width' => $normalized['main']['width'],
                    'height' => $normalized['main']['height'],
                    'sort_order' => $sortOrder,

                    'processing_status' => 'ready',
                    'is_current' => true,
                    'is_inline' => false,
                    'uploaded_by_user_id' =>
                        $document->created_by_user_id,
                ]);

                DocumentFile::create([
                    'document_id' => $document->id,
                    'parent_file_id' => $photo->id,

                    'source_archive_file_id' => $archive->id,
                    'source_archive_entry_id' => $entry->id,

                    'file_role' => 'thumbnail',
                    'original_name' =>
                        'thumbnail-' . $photo->id . '.jpg',
                    'stored_name' => basename($thumbnailPath),

                    'storage_disk' => $diskName,
                    'storage_path' => $thumbnailPath,

                    'extension' => 'jpg',
                    'mime_type' => 'image/jpeg',
                    'file_size' =>
                        $normalized['thumbnail']['size'],
                    'sha256' =>
                        $normalized['thumbnail']['sha256'],

                    'width' =>
                        $normalized['thumbnail']['width'],
                    'height' =>
                        $normalized['thumbnail']['height'],

                    'processing_status' => 'ready',
                    'is_current' => true,
                    'is_inline' => false,
                    'uploaded_by_user_id' =>
                        $document->created_by_user_id,
                ]);

                /*
                 * Состав документа изменился.
                 * Архив фотографий будет собран заново
                 * по текущему составу галереи.
                 */
                $document->content_revision =
                    (int) $document->content_revision + 1;

                $document->archive_status = 'pending';
                $document->archive_error = null;
                $document->updated_by_user_id =
                    $document->created_by_user_id;
                $document->save();

                return true;
            });

            if (!$registered) {
                $this->deletePaths($diskName, $storedPaths);
            }
        } finally {
            fclose($normalized['main']['stream']);
            fclose($normalized['thumbnail']['stream']);
        }
    }

    private function importOtherFile(
        DocumentFile $archive,
        ArchiveEntry $entry,
        string $temporaryPath,
        string $mime,
        string $importKey
    ): void {
        /*
         * SHA-256 вычисляем по локальному извлечённому файлу,
         * до отправки в Storage.
         */
        $sha256 = hash_file('sha256', $temporaryPath);
        $size = filesize($temporaryPath);

        if ($sha256 === false || $size === false) {
            throw new RuntimeException(
                'Не удалось проверить извлечённый файл.'
            );
        }

        if ($size !== (int) $entry->uncompressed_size) {
            throw new RuntimeException(
                'Размер извлечённого файла не совпадает с каталогом.'
            );
        }

        $sourceDocument = Document::query()
            ->findOrFail($archive->document_id);

        $diskName = $archive->storage_disk;
        $applicationId = (int) $sourceDocument->application_id;

        $extension = strtolower(
            (string) pathinfo(
                $entry->entry_path,
                PATHINFO_EXTENSION
            )
        );

        if (
            $extension === ''
            || !preg_match('/^[a-z0-9]{1,20}$/i', $extension)
        ) {
            $extension = 'bin';
        }

        $targetPath = sprintf(
            'applications/%d/documents/sources/%s.%s',
            $applicationId,
            Str::uuid(),
            $extension
        );

        /*
         * true только тогда, когда именно этот объект Storage
         * зарегистрирован в БД текущей операцией.
         */
        $registered = false;

        try {
            $stream = fopen($temporaryPath, 'rb');

            if ($stream === false) {
                throw new RuntimeException(
                    'Не удалось открыть извлечённый файл.'
                );
            }

            try {
                $stored = Storage::disk($diskName)->put(
                    $targetPath,
                    $stream,
                    ['visibility' => 'private']
                );
            } finally {
                fclose($stream);
            }

            if (
                !$stored
                || (int) Storage::disk($diskName)->size($targetPath)
                !== $size
            ) {
                throw new RuntimeException(
                    'Не удалось сохранить извлечённый файл.'
                );
            }

            $registered = DB::transaction(function () use ($archive, $entry, $importKey, $diskName, $targetPath, $mime, $extension, $sha256, $size, $applicationId): bool {
                /*
                 * Блокировка совпадает с importImage():
                 * две задачи этого архива не публикуют один
                 * элемент одновременно.
                 */
                $sourceDocument = Document::query()
                    ->where('application_id', $applicationId)
                    ->lockForUpdate()
                    ->findOrFail($archive->document_id);

                if (
                    $sourceDocument->is_archived
                    || $sourceDocument->lifecycle_status === 'deleted'
                ) {
                    throw new RuntimeException(
                        'Исходный документ удалён или архивирован.'
                    );
                }

                $alreadyImported = DocumentFile::withTrashed()
                    ->where('archive_import_key', $importKey)
                    ->exists();

                if ($alreadyImported) {
                    return false;
                }

                $document = Document::create([
                    'application_id' => $applicationId,
                    'document_type_id' => null,

                    'title' => mb_substr(
                        $entry->entry_path,
                        0,
                        255
                    ),

                    'source_type' => 'archive_import',
                    'lifecycle_status' => 'active',
                    'visibility_scope' => 'internal',

                    'created_by_user_id' =>
                        $sourceDocument->created_by_user_id,

                    'updated_by_user_id' =>
                        $sourceDocument->created_by_user_id,
                ]);

                DocumentFile::create([
                    'document_id' => $document->id,

                    'source_archive_file_id' => $archive->id,
                    'source_archive_entry_id' => $entry->id,
                    'archive_import_key' => $importKey,

                    'file_role' => 'original',
                    'original_name' => basename(
                        $entry->entry_path
                    ),
                    'stored_name' => basename($targetPath),

                    'storage_disk' => $diskName,
                    'storage_path' => $targetPath,

                    'extension' => $extension,
                    'mime_type' => $mime,
                    'file_size' => $size,
                    'sha256' => $sha256,

                    'processing_status' => 'ready',
                    'is_current' => true,
                    'is_inline' => false,

                    'uploaded_by_user_id' =>
                        $sourceDocument->created_by_user_id,
                ]);

                return true;
            });
        } finally {
            /*
             * Если запись уже существовала либо транзакция
             * завершилась ошибкой — новая рабочая копия
             * в Storage не должна остаться бесхозной.
             */
            if (!$registered) {
                try {
                    Storage::disk($diskName)->delete($targetPath);
                } catch (Throwable $cleanupError) {
                    Log::warning(
                        'Не удалось удалить непривязанный файл импорта.',
                        [
                            'archive_file_id' => $archive->id,
                            'storage_path' => $targetPath,
                            'error' => $cleanupError->getMessage(),
                        ]
                    );
                }
            }
        }
    }

    private function copyArchiveToTemporary(
        DocumentFile $archive
    ): string {
        $temporaryPath = tempnam(
            sys_get_temp_dir(),
            'mandarin-import-'
        );

        if ($temporaryPath === false) {
            throw new RuntimeException(
                'Не удалось создать рабочую копию архива.'
            );
        }

        try {
            $source = Storage::disk($archive->storage_disk)
                ->readStream($archive->storage_path);

            $destination = fopen($temporaryPath, 'wb');

            if (
                !is_resource($source)
                || $destination === false
            ) {
                if (is_resource($source)) {
                    fclose($source);
                }

                if (is_resource($destination)) {
                    fclose($destination);
                }

                throw new RuntimeException(
                    'Не удалось открыть архив для импорта.'
                );
            }

            try {
                $bytes = stream_copy_to_stream(
                    $source,
                    $destination
                );
            } finally {
                fclose($source);
                fclose($destination);
            }

            if (
                $bytes === false
                || $bytes !== (int) $archive->file_size
            ) {
                throw new RuntimeException(
                    'Размер рабочей копии архива не совпадает.'
                );
            }

            return $temporaryPath;
        } catch (Throwable $error) {
            @unlink($temporaryPath);

            throw $error;
        }
    }

    private function storeResult(
        string $diskName,
        string $path,
        $stream,
        int $expectedSize
    ): void {
        if (!rewind($stream)) {
            throw new RuntimeException(
                'Не удалось подготовить файл к сохранению.'
            );
        }

        $stored = Storage::disk($diskName)->put(
            $path,
            $stream,
            ['visibility' => 'private']
        );

        if (
            !$stored
            || (int) Storage::disk($diskName)->size($path)
            !== $expectedSize
        ) {
            Storage::disk($diskName)->delete($path);

            throw new RuntimeException(
                'Не удалось сохранить подготовленный файл.'
            );
        }
    }

    private function deletePaths(
        string $diskName,
        array $paths
    ): void {
        foreach ($paths as $path) {
            Storage::disk($diskName)->delete($path);
        }
    }

    private function isSupportedImage(string $mime): bool
    {
        return in_array($mime, [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/heic',
            'image/heif',
            'image/avif',
            'image/tiff',
        ], true);
    }

    private function importKey(
        DocumentFile $archive,
        ArchiveEntry $entry
    ): string {
        return hash(
            'sha256',
            $archive->id
            . "\0"
            . (string) $entry->entry_path
        );
    }

    private function safeError(string $message): string
    {
        $message = preg_replace(
            '/[^\P{C}\n\t]+/u',
            '',
            $message
        );

        return mb_substr(
            trim($message ?: 'Ошибка импорта архива.'),
            0,
            1000
        );
    }
}