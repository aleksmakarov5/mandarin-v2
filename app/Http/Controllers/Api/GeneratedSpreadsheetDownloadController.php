<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Document;
use App\Models\DocumentFile;
use App\Services\PrintForms\PrintFormDocumentName;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class GeneratedSpreadsheetDownloadController extends Controller
{
    public function __invoke(int $applicationId, int $documentId)
    {
        $application = Application::findOrFail($applicationId);
        Gate::authorize('view', $application);
        Gate::authorize('viewDocuments', $application);
        Gate::authorize('viewFinance', $application);
        $document = Document::query()->where('application_id', $applicationId)->findOrFail($documentId);
        abort_unless($document->source_type === 'print_form' && $document->lifecycle_status === 'active'
            && !(bool) $document->is_archived, 404);
        $file = DocumentFile::query()->where('document_id', $document->id)
            ->where('file_role', 'generated_xlsx')->where('extension', 'xlsx')
            ->where('is_current', true)->where('processing_status', 'ready')->latest('id')->firstOrFail();
        $disk = Storage::disk($file->storage_disk);
        abort_unless($disk->exists($file->storage_path), 404);
        $stream = $disk->readStream($file->storage_path);
        if (!is_resource($stream)) {
            throw new RuntimeException('Не удалось открыть Excel-документ.');
        }
        return response()->streamDownload(function () use ($stream): void {
            try { fpassthru($stream); } finally { fclose($stream); }
        }, PrintFormDocumentName::fileName($document->title, 'xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
