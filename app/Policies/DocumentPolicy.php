<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class DocumentPolicy
{
    /**
     * Просмотр внутреннего документа.
     *
     * Требуются:
     * - действующий документ;
     * - доступ к его делу;
     * - право просмотра документов дела.
     */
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

        /*
         * Поддерживаем подтверждённый режим видимости.
         * Неизвестные значения и NULL не открывают доступ.
         */
        if ($document->visibility_scope !== 'internal') {
            return false;
        }

        $application = $document->application;

        if (!$application) {
            return false;
        }

        $gate = Gate::forUser($user);

        return $gate->allows('view', $application)
            && $gate->allows('viewDocuments', $application);
    }
}