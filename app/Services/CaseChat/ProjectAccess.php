<?php

namespace App\Services\CaseChat;

use App\Models\Application;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

class ProjectAccess
{
    private ?array $applicationServiceColumns = null;

    public function role(
        User $user,
        ?Model $application = null
    ): ?string {
        if ($user->isSystemAdmin()) {
            return 'staff';
        }

        if ($application !== null) {
            if (!$this->canAccessApplication($user, $application)) {
                return null;
            }

            $branchId = $this->applicationBranchId($application);

            if (
                $this->branchRolesQuery($user, [8, 9])
                    ->where('our_company_id', $branchId)
                    ->exists()
            ) {
                return 'staff';
            }

            if (
                $this->branchRolesQuery($user)
                    ->where('our_company_id', $branchId)
                    ->whereIn('user_group_id', [8, 9])
                    ->exists()
            ) {
                return 'restricted';
            }

            if ($this->userServiceId($user) > 0) {
                return 'restricted';
            }

            return null;
        }

        if ($this->branchRolesQuery($user, [8, 9])->exists()) {
            return 'staff';
        }

        if (
            $this->branchRolesQuery($user)
                ->whereIn('user_group_id', [8, 9])
                ->exists()
            || $this->userServiceId($user) > 0
        ) {
            return 'restricted';
        }

        return null;
    }

    public function allowedBranchIds(User $user): array
    {
        if ($user->isSystemAdmin()) {
            return Application::query()
                ->whereNotNull('our_company')
                ->distinct()
                ->pluck('our_company')
                ->map(static fn($id): int => (int) $id)
                ->filter(static fn(int $id): bool => $id > 0)
                ->values()
                ->all();
        }

        return $this->branchRolesQuery($user)
            ->distinct()
            ->pluck('our_company_id')
            ->map(static fn($id): int => (int) $id)
            ->filter(static fn(int $id): bool => $id > 0)
            ->values()
            ->all();
    }

    public function application(
        User $user,
        int $id
    ): Model {
        $application = Application::query()->findOrFail($id);

        Gate::forUser($user)->authorize(
            'view',
            $application
        );

        abort_unless(
            $this->canAccessApplication($user, $application),
            403,
            'Чат этого дела недоступен.'
        );

        return $application;
    }

    public function recipients(Model $app)
    {
        abort_unless(
            $app instanceof Application,
            403,
            'Некорректное дело.'
        );

        $branchId = $this->applicationBranchId($app);

        abort_unless(
            $branchId > 0,
            403,
            'У дела не определён филиал.'
        );

        return User::query()
            ->whereHas(
                'branchRoles',
                function (Builder $query) use ($branchId): void {
                    $query
                        ->where('our_company_id', $branchId)
                        ->where('is_active', true)
                        ->whereHas('role');
                }
            )
            ->orderBy('last_name')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->filter(
                fn(User $user): bool =>
                    $this->canAccessApplication($user, $app)
            )
            ->values();
    }

    public function scopeMessages(
        $query,
        User $user
    ): void {
        if ($user->isSystemAdmin()) {
            return;
        }

        $query->where(function ($visible) use ($user): void {
            $visible
                ->where(
                    'case_chat_messages.author_id',
                    $user->id
                )
                ->orWhereExists(function ($recipient) use ($user): void {
                    $recipient
                        ->selectRaw('1')
                        ->from('case_chat_recipients as visible_recipient')
                        ->whereColumn(
                            'visible_recipient.message_id',
                            'case_chat_messages.id'
                        )
                        ->where(
                            'visible_recipient.user_id',
                            $user->id
                        );
                })
                ->orWhereIn(
                    'case_chat_messages.application_id',
                    $this->staffApplicationIds($user)
                );
        });
    }

    public function scopeApplications(
        $query,
        User $user
    ): void {
        if ($user->isSystemAdmin()) {
            return;
        }

        $applicationQuery = Application::query();

        $applicationQuery->where(function ($allowed) use ($user, $applicationQuery): void {
            /*
             * Любая активная роль филиала,
             * кроме одной лишь роли СТО.
             *
             * Роль СПМ позволяет видеть дело,
             * но scopeMessages всё равно ограничивает
             * его сообщения.
             */
            $allowed->whereIn(
                $applicationQuery
                    ->getModel()
                    ->qualifyColumn('our_company'),
                $this->branchRolesQuery($user, [8])
                    ->select('our_company_id')
            );

            $serviceId = $this->userServiceId($user);

            if ($serviceId <= 0) {
                return;
            }

            foreach (
                $this->applicationServiceColumns()
                as $column
            ) {
                $allowed->orWhere(
                    $applicationQuery
                        ->getModel()
                        ->qualifyColumn($column),
                    $serviceId
                );
            }
        });

        $query->whereIn(
            'case_chat_messages.application_id',
            $applicationQuery->select(
                $applicationQuery
                    ->getModel()
                    ->qualifyColumn('id')
            )
        );
    }

    private function staffApplicationIds(User $user)
    {
        if ($user->isSystemAdmin()) {
            return Application::query()->select('id');
        }

        return Application::query()
            ->whereIn(
                'our_company',
                $this->branchRolesQuery($user, [8, 9])
                    ->select('our_company_id')
            )
            ->select('id');
    }

    private function branchRolesQuery(
        User $user,
        array $excludedRoleIds = []
    ): Builder {
        /*
         * branchRoles() возвращает HasMany.
         * getQuery() возвращает Eloquent\Builder,
         * сохраняя ограничение связи user_id = текущий пользователь.
         */
        $query = $user->branchRoles()->getQuery()
            ->where('is_active', true)
            ->where('our_company_id', '>', 0)
            ->whereHas('role');

        if ($excludedRoleIds !== []) {
            $query->whereNotIn(
                'user_group_id',
                $excludedRoleIds
            );
        }

        return $query;
    }

    private function canAccessApplication(
        User $user,
        Model $application
    ): bool {
        if (!$application instanceof Application) {
            return false;
        }

        if ($user->isSystemAdmin()) {
            return true;
        }

        if (
            !Gate::forUser($user)->allows(
                'view',
                $application
            )
        ) {
            return false;
        }

        $branchId = $this->applicationBranchId(
            $application
        );

        if ($branchId <= 0) {
            return false;
        }

        /*
         * Совпадает с ApplicationPolicy:
         * активная роль филиала, кроме одной только СТО.
         */
        if (
            $this->branchRolesQuery($user, [8])
                ->where('our_company_id', $branchId)
                ->exists()
        ) {
            return true;
        }

        $serviceId = $this->userServiceId($user);

        if ($serviceId <= 0) {
            return false;
        }

        $attributes = $application->getAttributes();

        foreach (
            $this->applicationServiceColumns()
            as $column
        ) {
            if (
                (int) ($attributes[$column] ?? 0)
                === $serviceId
            ) {
                return true;
            }
        }

        return false;
    }

    private function applicationBranchId(
        Model $application
    ): int {
        return (int) (
            $application->getAttribute('our_company')
            ?? $application->getAttribute('our_company_id')
            ?? $application->getAttribute('id_our_company')
            ?? 0
        );
    }

    private function userServiceId(User $user): int
    {
        if (!method_exists($user, 'getServiceId')) {
            return 0;
        }

        return max(
            0,
            (int) ($user->getServiceId() ?? 0)
        );
    }

    private function applicationServiceColumns(): array
    {
        if ($this->applicationServiceColumns !== null) {
            return $this->applicationServiceColumns;
        }

        $model = new Application();

        $columns = Schema::getColumnListing(
            $model->getTable()
        );

        return $this->applicationServiceColumns = array_values(
            array_intersect(
                [
                    'id_service',
                    'service_id',
                ],
                $columns
            )
        );
    }
}