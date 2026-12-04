<?php

namespace App\Services\CaseChat;

use App\Models\Application;
use App\Models\User;
use App\Support\ApplicationRegistryTabs;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Facades\Gate;
use UnexpectedValueException;

final class RegistryUnreadSummary
{
    public function enrich(
        array $summary,
        User $user
    ): array {
        $byCase = $summary['by_case'] ?? [];

        if ($byCase instanceof Arrayable) {
            $byCase = $byCase->toArray();
        }

        if (!is_array($byCase)) {
            throw new UnexpectedValueException(
                'Поле by_case в summary чата должно быть массивом.'
            );
        }

        /*
         * Берём только положительные значения уже
         * рассчитанного сервером summary текущего пользователя.
         */
        $unreadByCase = [];

        foreach ($byCase as $applicationId => $count) {
            $applicationId = (int) $applicationId;
            $count = (int) $count;

            if ($applicationId > 0 && $count > 0) {
                $unreadByCase[$applicationId] = $count;
            }
        }

        $byTab = array_fill_keys(
            array_keys(ApplicationRegistryTabs::MAP),
            0
        );

        if ($unreadByCase === []) {
            $summary['by_tab'] = $byTab;

            return $summary;
        }

        $model = new Application();
        $table = $model->getTable();

        $columns = $model
            ->getConnection()
            ->getSchemaBuilder()
            ->getColumnListing($table);

        /*
         * Тот же порядок выбора колонок,
         * что и в ApplicationController::index().
         */
        $branchColumn = $this->firstColumn(
            [
                'our_company',
                'our_company_id',
                'id_our_company',
            ],
            $columns
        );

        $serviceColumn = $this->firstColumn(
            [
                'id_service',
                'service_id',
            ],
            $columns
        );

        $isSystemAdmin = $user->isSystemAdmin();
        $gate = Gate::forUser($user);

        $operationalBranches = [];
        $otherBranches = [];
        $ownServiceId = 0;

        if (!$isSystemAdmin) {
            $roles = $user->branchRoles()
                ->where('is_active', true)
                ->whereHas('role')
                ->get([
                    'our_company_id',
                    'user_group_id',
                ]);

            /*
             * Запросы и Направления:
             * исключается только роль СТО.
             */
            $operationalBranches = $roles
                ->filter(
                    static fn($role): bool =>
                        (int) $role->user_group_id !== 8
                )
                ->pluck('our_company_id')
                ->map(static fn($id): int => (int) $id)
                ->filter(static fn(int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all();

            /*
             * Приёмка, Архив, Корзина:
             * исключаются роли СТО и СПМ.
             */
            $otherBranches = $roles
                ->filter(
                    static fn($role): bool =>
                        !in_array(
                            (int) $role->user_group_id,
                            [8, 9],
                            true
                        )
                )
                ->pluck('our_company_id')
                ->map(static fn($id): int => (int) $id)
                ->filter(static fn(int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all();

            $ownServiceId = (int) (
                $user->getServiceId() ?? 0
            );
        }

        /*
         * Ограничиваем размер IN-параметров.
         * Запросов на каждую строку реестра нет.
         */
        $applicationChunks = array_chunk(
            array_keys($unreadByCase),
            1000
        );

        foreach (ApplicationRegistryTabs::MAP as $tab => $statuses) {
            if (!$gate->allows('viewRegistryTab', [$tab])) {
                continue;
            }

            $isOperational = in_array(
                $tab,
                ['requests', 'applications'],
                true
            );

            $branchIds = $isOperational
                ? $operationalBranches
                : $otherBranches;

            $serviceId = $isOperational
                ? $ownServiceId
                : 0;

            $hasBranchAccess = $branchColumn !== null
                && $branchIds !== [];

            $hasServiceAccess = $serviceColumn !== null
                && $serviceId > 0;

            foreach ($applicationChunks as $applicationIds) {
                $query = Application::query()
                    ->whereIn(
                        "{$table}.id",
                        $applicationIds
                    )
                    ->whereIn(
                        "{$table}.id_status",
                        $statuses
                    );

                if (!$isSystemAdmin) {
                    $query->where(
                        function ($scope) use ($table, $branchColumn, $serviceColumn, $branchIds, $serviceId, $hasBranchAccess, $hasServiceAccess): void {
                            if ($hasBranchAccess) {
                                $scope->whereIn(
                                    "{$table}.{$branchColumn}",
                                    $branchIds
                                );
                            }

                            if ($hasServiceAccess) {
                                $method = $hasBranchAccess
                                    ? 'orWhere'
                                    : 'where';

                                $scope->{$method}(
                                    "{$table}.{$serviceColumn}",
                                    $serviceId
                                );
                            }

                            if (
                                !$hasBranchAccess
                                && !$hasServiceAccess
                            ) {
                                $scope->whereRaw('1 = 0');
                            }
                        }
                    );
                }

                foreach ($query->pluck("{$table}.id") as $id) {
                    $byTab[$tab] += $unreadByCase[(int) $id];
                }
            }
        }

        /*
         * Прежние by_case и total не изменяем.
         * Добавляем только распределение по вкладкам.
         */
        $summary['by_tab'] = $byTab;

        return $summary;
    }

    private function firstColumn(
        array $candidates,
        array $existing
    ): ?string {
        foreach ($candidates as $column) {
            if (in_array($column, $existing, true)) {
                return $column;
            }
        }

        return null;
    }
}