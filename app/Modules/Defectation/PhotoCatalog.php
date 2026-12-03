<?php
namespace App\Modules\Defectation;
use App\Models\Document;
use App\Models\DocumentFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
final class PhotoCatalog
{
    public function query(int $documentId)
    {
        return DocumentFile::query()->where('document_id', $documentId)
            ->where('is_current', true)->where('processing_status', 'ready')->whereIn('file_role', $this->roles())
            ->where('mime_type', 'like', 'image/%')->orderBy('sort_order')->orderBy('id');
    }
    public function document(int $applicationId, int $documentId): Document
    {
        $q = Document::query()->where('application_id', $applicationId);
        if (Schema::hasColumn('documents', 'is_archived'))
            $q->where('is_archived', false);
        if (Schema::hasColumn('documents', 'lifecycle_status'))
            $q->where('lifecycle_status', '!=', 'deleted');
        return $q->findOrFail($documentId);
    }
    public function photos(int $documentId): Collection
    {
        $limit = (int) config('defectation.max_photos', 10000);
        $items = $this->query($documentId)->limit($limit + 1)->get();
        abort_if($items->count() > $limit, 422, 'Превышен лимит фотографий комплекта.');
        return $items;
    }
    public function view(int $appId, Document $document, ?Collection $photos = null): array
    {
        $photos = $photos ?? $this->photos((int) $document->id);
        return [
            'id' => (int) $document->id,
            'title' => (string) $document->title,
            'revision' => (int) ($document->content_revision ?? 0),
            'photos' => $photos->values()->map(fn($p, $i) => [
                'id' => (int) $p->id,
                'number' => $i + 1,
                'name' => (string) $p->original_name,
                'width' => $p->width ?? null,
                'height' => $p->height ?? null,
                'url' => "/api/applications/{$appId}/defectation/photos/{$p->id}",
                'thumbnail_url' => "/api/applications/{$appId}/defectation/photos/{$p->id}?thumbnail=1",
            ])->all()
        ];
    }
    public function roles(): array
    {
        $roles = config('defectation.photo_roles');

        if (!is_array($roles) || $roles === []) {
            throw new \RuntimeException(
                'Не настроен список ролей фотографий: '
                . 'config/defectation.php → photo_roles. '
                . 'Ожидается непустой массив.'
            );
        }

        foreach ($roles as $role) {
            if (
                !is_string($role)
                || trim($role) === ''
                || $role !== trim($role)
            ) {
                throw new \RuntimeException(
                    'Некорректная настройка defectation.photo_roles: '
                    . 'каждая роль должна быть непустой строкой '
                    . 'без пробелов по краям.'
                );
            }
        }

        return array_values(array_unique($roles));
    }

}
