<?php
namespace App\Services\CaseChat;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use App\Services\CaseChat\RegistryUnreadSummary;

class ChatService
{
    public ProjectAccess $access;
    private RegistryUnreadSummary $registryUnreadSummary;

    public function __construct(
        ProjectAccess $access,
        RegistryUnreadSummary $registryUnreadSummary
    ) {
        $this->access = $access;
        $this->registryUnreadSummary = $registryUnreadSummary;
    }
    public function query(User $user, ?int $applicationId = null)
    {
        $q = DB::table('case_chat_messages');
        $this->access->scopeApplications($q, $user);
        $this->access->scopeMessages($q, $user);
        if ($applicationId !== null)
            $q->where('case_chat_messages.application_id', $applicationId);
        return $q;
    }
    public function serialize($rows, User $user): array
    {
        $ids = collect($rows)->pluck('id')->all();
        if (!$ids)
            return [];
        $recipients = DB::table('case_chat_recipients')->whereIn('message_id', $ids)
            ->leftJoin('users', 'users.id', '=', 'case_chat_recipients.user_id')
            ->select('case_chat_recipients.*', 'users.name')->get()->groupBy('message_id');
        $files = DB::table('case_chat_attachments')->whereIn('message_id', $ids)->get()->groupBy('message_id');
        $authorIds = collect($rows)->pluck('author_id');
        $parents = $this->query($user)->whereIn('case_chat_messages.id', collect($rows)->pluck('reply_to_id')->filter())->get()->keyBy('id');
        $names = User::query()->whereIn('id', $authorIds->merge($parents->pluck('author_id')))->pluck('name', 'id');
        return collect($rows)->map(function ($m) use ($user, $recipients, $files, $parents, $names) {
            $rs = $recipients->get($m->id, collect());
            $mine = $rs->firstWhere('user_id', $user->id);
            $p = $m->reply_to_id ? $parents->get($m->reply_to_id) : null;
            return [
                'id' => $m->id,
                'application_id' => $m->application_id,
                'author_id' => $m->author_id,
                'author_name' => $names->get($m->author_id, 'Удалённый сотрудник'),
                'body' => $m->body,
                'client_token' => (int) $m->author_id === (int) $user->id ? $m->client_token : null,
                'audience' => $m->audience,
                'created_at' => \Illuminate\Support\Carbon::parse($m->created_at)->toIso8601String(),
                'is_unread' => $mine && !$mine->read_at,
                'can_mark_unread' => $mine !== null,
                'reply' => $p ? [
                    'id' => $p->id,
                    'author_name' => $names->get($p->author_id, 'Сотрудник'),
                    'body' => mb_substr($p->body ?? '', 0, 240)
                ] : null,
                'reply_unavailable' => $m->reply_to_id !== null && !$p,
                'recipients' => $rs->map(fn($r) => ['id' => $r->user_id, 'name' => $r->name ?? 'Удалённый сотрудник'])->values(),
                'attachments' => $files
                    ->get($m->id, collect())
                    ->map(function ($f) {
                        $isChatImage = $f->disk ===
                            \App\Services\CaseChat\ChatImages::DISK;

                        /*
                         * Относительные адреса:
                         * используем тот же домен и порт,
                         * на котором пользователь открыл CRM.
                         */
                        $url = $isChatImage
                            ? '/api/case-chat/image-attachments/' . $f->id
                            : '/api/case-chat/attachments/' . $f->id;

                        return [
                            'id' => (int) $f->id,
                            'name' => $f->original_name,
                            'size' => (int) $f->size,
                            'mime' => $f->mime,
                            'url' => $url,

                            'thumbnail_url' => $isChatImage
                                ? $url . '?thumbnail=1'
                                : null,
                        ];
                    })
                    ->values(),
            ];
        })->values()->all();
    }
    public function summary(User $user): array
    {
        $rows = $this->query($user)
            ->join(
                'case_chat_recipients as cr',
                'cr.message_id',
                '=',
                'case_chat_messages.id'
            )
            ->where('cr.user_id', $user->id)
            ->whereNull('cr.read_at')
            ->select('case_chat_messages.application_id')
            ->selectRaw('COUNT(*) as unread')
            ->groupBy('case_chat_messages.application_id')
            ->get();

        $byCase = [];

        foreach ($rows as $row) {
            $applicationId = (int) $row->application_id;
            $unread = (int) $row->unread;

            if ($applicationId > 0 && $unread > 0) {
                $byCase[(string) $applicationId] = $unread;
            }
        }

        $summary = [
            /*
             * Оставляем массивом, а не (object).
             * RegistryUnreadSummary использует его для by_tab.
             */
            'by_case' => $byCase,
            'total' => array_sum($byCase),
        ];

        return $this->registryUnreadSummary->enrich(
            $summary,
            $user
        );
    }
}
