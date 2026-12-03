<?php

namespace App\Modules\Defectation;

use App\Models\Application;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class Access
{
    public function application(
        User $user,
        Application $app,
        bool $edit = false
    ): void {
        $gate = Gate::forUser($user);

        $gate->authorize('view', $app);

        $gate->authorize(
            config(
                'defectation.read_ability',
                'viewDocuments'
            ),
            $app
        );

        if ($edit) {
            $gate->authorize(
                config(
                    'defectation.edit_ability',
                    'manageDocuments'
                ),
                $app
            );
        }
    }

    public function document(
        User $user,
        Document $doc
    ): void {
        /*
         * Эти ограничения действуют независимо
         * от административного Gate::before.
         */
        abort_if(
            $doc->trashed()
            || $doc->is_archived
            || $doc->lifecycle_status === 'deleted',
            404,
            'Фотокомплект недоступен.'
        );

        Gate::forUser($user)->authorize(
            config(
                'defectation.document_view_ability',
                'view'
            ),
            $doc
        );
    }

    public function canGenerate(
        User $user,
        Application $app
    ): bool {
        /*
         * Для обычного пользователя проверяем роли
         * только в филиале текущего дела.
         *
         * Системный администратор следует существующей
         * политике полного доступа.
         */
        if (!$user->isSystemAdmin()) {
            $branchId = $this->branchId($app);

            if ($branchId <= 0) {
                return false;
            }

            if (
                $user->isSto($branchId)
                || $user->isSpm($branchId)
            ) {
                return false;
            }
        }

        $gate = Gate::forUser($user);

        /*
         * Кнопка доступна только при выполнении всех
         * проверок, которые нужны серверной операции.
         */
        return $gate->allows('view', $app)
            && $gate->allows(
                config(
                    'defectation.read_ability',
                    'viewDocuments'
                ),
                $app
            )
            && $gate->allows(
                config(
                    'defectation.edit_ability',
                    'manageDocuments'
                ),
                $app
            )
            && $gate->allows(
                config(
                    'defectation.generate_ability',
                    'generateHiddenDamageAct'
                ),
                $app
            );
    }

    public function generate(
        User $user,
        Application $app
    ): void {
        $this->application($user, $app, true);

        abort_unless(
            $this->canGenerate($user, $app),
            403,
            'Создание АСП недоступно для вашей роли.'
        );
    }

    private function branchId(Application $app): int
    {
        $attributes = $app->getAttributes();

        return (int) (
            $attributes['our_company']
            ?? $attributes['our_company_id']
            ?? $attributes['id_our_company']
            ?? 0
        );
    }
}