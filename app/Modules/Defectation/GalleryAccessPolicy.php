<?php

namespace App\Modules\Defectation;

use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class GalleryAccessPolicy
{
    public function view(
        User $user,
        Document $document
    ): bool {
        if (
            $document->trashed()
            || $document->is_archived
            || $document->lifecycle_status === 'deleted'
        ) {
            return false;
        }

        $application = $document->application;

        if (!$application) {
            return false;
        }

        $gate = Gate::forUser($user);

        if (!$gate->allows('view', $application)) {
            return false;
        }

        if (
            !$gate->allows(
                config(
                    'defectation.read_ability',
                    'viewDefectation'
                ),
                $application
            )
        ) {
            return false;
        }

        /*
         * Существующий доступ к конкретному документу
         * сохраняется без изменений.
         */
        if ($gate->allows('view', $document)) {
            return true;
        }

        /*
         * Дополнительный доступ только внутри дефектовки.
         *
         * Неизвестные режимы видимости не разрешаем.
         */
        if ($document->visibility_scope !== 'internal') {
            return false;
        }

        $attributes = $application->getAttributes();

        $branchId = (int) (
            $attributes['our_company']
            ?? $attributes['our_company_id']
            ?? $attributes['id_our_company']
            ?? 0
        );

        $isSpm = $branchId > 0
            && $user->isSpm($branchId);

        $attributes = $application->getAttributes();

        $applicationServiceId = (int) (
            $attributes['id_service']
            ?? $attributes['service_id']
            ?? 0
        );

        $userServiceId = $user->getServiceId();

        $isAssignedService = $applicationServiceId > 0
            && $userServiceId !== null
            && $applicationServiceId === $userServiceId;

        if (!$isSpm && !$isAssignedService) {
            return false;
        }

        /*
         * Только уже связанный с дефектовкой фотокомплект.
         * Удалённые таблицы не предоставляют доступ:
         * стандартный запрос Sheet учитывает SoftDeletes.
         */
        return Sheet::query()
            ->where('application_id', $application->id)
            ->where('gallery_document_id', $document->id)
            ->exists();
    }
}