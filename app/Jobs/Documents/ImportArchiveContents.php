<?php

namespace App\Jobs\Documents;

use App\Models\DocumentFile;
use App\Services\Documents\ArchiveImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ImportArchiveContents implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;
    public int $timeout = 3600;
    public int $uniqueFor = 3900;

    public function __construct(
        public int $archiveFileId
    ) {
    }

    public function uniqueId(): string
    {
        return 'archive-import:' . $this->archiveFileId;
    }

    public function handle(
        ArchiveImportService $service
    ): void {
        $archive = DocumentFile::query()
            ->where('is_current', true)
            ->whereIn('file_role', [
                'original',
                'archive',
            ])
            ->findOrFail($this->archiveFileId);

        $service->import($archive);
    }

    public function failed(?Throwable $error): void
    {
        DocumentFile::query()
            ->whereKey($this->archiveFileId)
            ->update([
                'archive_import_status' => 'failed',
                'archive_import_error' => mb_substr(
                    $error?->getMessage()
                    ?: 'Ошибка импорта архива.',
                    0,
                    1000
                ),
            ]);
    }
}