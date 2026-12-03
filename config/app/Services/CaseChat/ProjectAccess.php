<?php
namespace App\Services\CaseChat;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Единственное место привязки к филиалам/ролям/доступу проекта. */
class ProjectAccess
{
    public function role(User $user): ?string
    {
        $raw = $user->getAttribute(config('case_chat.user_role_column'));
        if (!is_string($raw)) return null;
        $role = mb_strtolower(trim($raw));
        if (in_array($role, config('case_chat.staff_roles'), true)) return 'staff';
        if (in_array($role, config('case_chat.restricted_roles'), true)) return 'restricted';
        return null; // Неизвестная роль НЕ получает права сотрудника.
    }
    public function allowedBranchIds(User $user): array
    {
        $id = $user->getAttribute(config('case_chat.user_branch_column'));
        return $this->role($user) && $id !== null ? [(int) $id] : [];
    }
    public function application(User $user, int $id): Model
    {
        $model = config('case_chat.application_model');
        $app = $model::query()->findOrFail($id);
        $branch = $app->getAttribute(config('case_chat.application_branch_column'));
        abort_unless($branch !== null && in_array((int) $branch, $this->allowedBranchIds($user), true), 403);
        // Если в проекте есть более строгий доступ к делу, добавьте его ЗДЕСЬ.
        return $app;
    }
    public function recipients(Model $app)
    {
        $q = User::query()->where(config('case_chat.user_branch_column'),
            $app->getAttribute(config('case_chat.application_branch_column')));
        if ($col = config('case_chat.user_active_column')) $q->where($col, true);
        return $q->get()->filter(fn ($u) => $this->role($u) !== null)->values();
    }
    public function scopeMessages($q, User $user): void
    {
        if ($this->role($user) === 'restricted') {
            $q->where(function ($q) use ($user) {
                $q->where('case_chat_messages.author_id', $user->id)
                    ->orWhereExists(function ($r) use ($user) {
                        $r->selectRaw('1')->from('case_chat_recipients as vr')
                            ->whereColumn('vr.message_id', 'case_chat_messages.id')->where('vr.user_id', $user->id);
                    });
            });
        } elseif ($this->role($user) !== 'staff') {
            $q->whereRaw('1 = 0');
        }
    }
    public function scopeApplications($q, User $user): void
    {
        $model = config('case_chat.application_model'); $table = (new $model)->getTable();
        $column = config('case_chat.application_branch_column');
        $q->whereIn('case_chat_messages.application_id', DB::table($table)
            ->select('id')->whereIn($column, $this->allowedBranchIds($user)));
        // При дополнительных ACL синхронно сузьте этот scope, а не только application().
    }
}
