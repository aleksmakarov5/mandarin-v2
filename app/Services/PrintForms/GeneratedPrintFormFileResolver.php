<?php

namespace App\Services\PrintForms;

use App\Models\Document;
use App\Models\DocumentFile;

class GeneratedPrintFormFileResolver
{
    public function resolve(Document $document): ?DocumentFile
    {
        return DocumentFile::query()
            ->where('document_id', $document->id)
            ->where('is_current', true)
            ->where('processing_status', 'ready')
            ->whereIn('file_role', ['generated_docx', 'generated_xlsx'])
            ->whereIn('extension', ['docx', 'xlsx'])
            ->orderByDesc('id')
            ->first();
    }
}
