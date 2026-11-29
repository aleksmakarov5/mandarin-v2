<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Document;
use App\Models\DocumentType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DocumentCategoryController extends Controller
{
    private const OTHER_TYPES = [
        'incoming' => 'incoming_other',
        'client' => 'client_other',
        'vehicle_movement' => 'vehicle_movement_other',
        'photo_archive' => 'photo_archive_other',
        'closing' => 'closing_other',
        'supporting' => 'supporting_other',
    ];

    public function update(
        Request $request,
        int $applicationId,
        int $documentId
    ): JsonResponse {
        $application = Application::findOrFail($applicationId);

        Gate::authorize('view', $application);
        Gate::authorize('manageDocuments', $application);

        $data = $request->validate([
            'category' => [
                'required',
                'string',
                'in:unassigned,' . implode(',', array_keys(self::OTHER_TYPES)),
            ],

            /*
             * Защита от переноса по устаревшей плитке.
             * Для нераспределённого документа передаётся NULL.
             */
            'expected_type_id' => [
                'present',
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        $result = DB::transaction(function () use ($applicationId, $documentId, $data, $request): array {
            $application = Application::query()
                ->lockForUpdate()
                ->findOrFail($applicationId);

            Gate::authorize('view', $application);
            Gate::authorize('manageDocuments', $application);

            $document = Document::query()
                ->where('application_id', $applicationId)
                ->where('is_archived', false)
                ->where('lifecycle_status', '!=', 'deleted')
                ->lockForUpdate()
                ->findOrFail($documentId);

            $expectedType = $data['expected_type_id'] === null
                ? null
                : (int) $data['expected_type_id'];

            $currentType = $document->document_type_id === null
                ? null
                : (int) $document->document_type_id;

            abort_unless(
                $currentType === $expectedType,
                409,
                'Тип документа уже изменён. Обновите список.'
            );

            $targetType = null;

            if ($data['category'] !== 'unassigned') {
                $targetType = DocumentType::query()
                    ->where('code', self::OTHER_TYPES[$data['category']])
                    ->where('category', $data['category'])
                    ->where('is_active', true)
                    ->first();

                abort_unless(
                    $targetType !== null,
                    422,
                    'Для категории не настроен активный тип «Прочее».'
                );
            }

            $document->document_type_id = $targetType?->id;
            $document->updated_by_user_id = $request->user()->id;
            $document->save();

            /*
             * Не меняем:
             * title, document_date, visibility_scope,
             * content_revision и файлы.
             *
             * Изменение классификации не должно менять
             * доступ, имя или состав ZIP.
             */
            return [
                'id' => (int) $document->id,
                'title' => $document->title,
                'category' => $data['category'],
                'document_type_id' => $targetType?->id,
            ];
        });

        return response()->json([
            'data' => $result,
        ])->header('Cache-Control', 'private, no-store');
    }
}