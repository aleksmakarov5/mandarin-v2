<?php
namespace App\Http\Controllers;
use App\Services\CaseChat\ChatService;
use App\Services\CaseChat\DocumentInbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CaseChatController extends Controller
{
    private ChatService $chat;
    public function __construct(ChatService $chat)
    {
        $this->chat = $chat;
    }
    public function context(Request $r, int $application)
    {
        $app = $this->chat->access->application($r->user(), $application);
        return [
            'user_id' => $r->user()->id,
            'role' => $this->chat->access->role($r->user(), $app),
            'recipients' => $this->chat->access->recipients($app)->map(fn($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'uploads_enabled' => (bool) config('case_chat.documents.enabled'),
            'max_files' => config('case_chat.max_files'),
            'max_file_kb' => config('case_chat.max_file_kb')
        ];
    }
    public function index(Request $r, int $application)
    {
        $this->chat->access->application($r->user(), $application);
        $data = $r->validate(['before' => 'nullable|integer|min:1', 'after' => 'nullable|integer|min:0']);
        if (isset($data['before'], $data['after']))
            abort(422, 'Укажите один курсор.');
        $q = $this->chat->query($r->user(), $application);
        $forward = isset($data['after']);
        if ($forward)
            $q->where('case_chat_messages.id', '>', $data['after']);
        if (isset($data['before']))
            $q->where('case_chat_messages.id', '<', $data['before']);
        $rows = $q->orderBy('case_chat_messages.id', $forward ? 'asc' : 'desc')->limit(51)->get();
        $more = $rows->count() > 50;
        $rows = $rows->take(50);
        if (!$forward)
            $rows = $rows->reverse()->values();
        return [
            'messages' => $this->chat->serialize($rows, $r->user()),
            'has_more' => $more,
            'oldest_id' => $rows->min('id'),
            'newest_id' => $rows->max('id')
        ];
    }
    public function show(Request $r, int $application, int $message)
    {
        $this->chat->access->application($r->user(), $application);
        $m = $this->chat->query($r->user(), $application)->where('case_chat_messages.id', $message)->first();
        abort_unless($m, 404);
        return ['message' => $this->chat->serialize([$m], $r->user())[0]];
    }
    public function store(Request $r, int $application, DocumentInbox $inbox)
    {
        $app = $this->chat->access->application($r->user(), $application);
        $d = $r->validate([
            'client_token' => 'required|uuid',
            'body' => 'nullable|string|max:10000',
            'audience' => ['required', Rule::in(['note', 'selected', 'all'])],
            'recipient_ids' => 'nullable|array|max:500',
            'recipient_ids.*' => 'integer|distinct|min:1',
            'reply_to_id' => 'nullable|integer|min:1',
            'files' => 'nullable|array|max:' . config('case_chat.max_files'),
            'files.*' => 'file|max:' . config('case_chat.max_file_kb') . '|mimes:' . config('case_chat.mimes'),
        ]);
        $existing = DB::table('case_chat_messages')->where('author_id', $r->user()->id)->where('client_token', $d['client_token'])->first();
        if ($existing) {
            abort_unless((int) $existing->application_id === $application, 409);
            return ['message' => $this->chat->serialize([$existing], $r->user())[0]];
        }
        $body = trim($d['body'] ?? '');
        $uploads = $r->file('files', []);
        if ($body === '' && !$uploads)
            throw ValidationException::withMessages(['body' => 'Напишите сообщение или приложите файл.']);
        if ($uploads)
            $inbox->assertReady();
        $eligible = $this->chat->access->recipients($app)->pluck('id')->map(fn($id) => (int) $id)->all();
        $ids = array_values(array_unique(array_map('intval', $d['recipient_ids'] ?? [])));
        if ($d['audience'] === 'all')
            $ids = array_values(array_diff($eligible, [(int) $r->user()->id]));
        if ($d['audience'] === 'note')
            $ids = [];
        if ($d['audience'] === 'selected' && !$ids)
            throw ValidationException::withMessages(['recipient_ids' => 'Выберите получателей.']);
        if (array_diff($ids, $eligible))
            throw ValidationException::withMessages(['recipient_ids' => 'Адресат недоступен в филиале дела.']);
        if (!empty($d['reply_to_id'])) {
            abort_unless($this->chat->query($r->user(), $application)->where('case_chat_messages.id', $d['reply_to_id'])->exists(), 404);
        }
        $stored = [];
        $disk = config('case_chat.disk');
        try {
            $id = DB::transaction(function () use ($r, $d, $body, $ids, $application, $uploads, $disk, $inbox, &$stored) {
                $now = now();
                $id = DB::table('case_chat_messages')->insertGetId([
                    'application_id' => $application,
                    'author_id' => $r->user()->id,
                    'client_token' => $d['client_token'],
                    'body' => $body ?: null,
                    'audience' => $d['audience'],
                    'reply_to_id' => $d['reply_to_id'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now
                ]);
                foreach ($ids as $uid) {
                    DB::table('case_chat_recipients')->insert([
                        'message_id' => $id,
                        'user_id' => $uid,
                        'read_at' => null,
                        'created_at' => $now,
                        'updated_at' => $now
                    ]);
                    DB::table('case_chat_notifications')->insert([
                        'message_id' => $id,
                        'user_id' => $uid,
                        'read_at' => null,
                        'created_at' => $now,
                        'updated_at' => $now
                    ]);
                }
                foreach ($uploads as $upload) {
                    $path = $upload->store('case-chat/' . $application, $disk);
                    if (!$path)
                        throw new \RuntimeException('Не удалось сохранить вложение.');
                    $stored[] = $path;
                    $name = mb_substr(preg_replace('/[\x00-\x1F\x7F\\\\\/]/u', '_', $upload->getClientOriginalName()), 0, 180);
                    $file = [
                        'disk' => $disk,
                        'path' => $path,
                        'original_name' => $name,
                        'mime' => $upload->getMimeType() ?: 'application/octet-stream',
                        'size' => $upload->getSize()
                    ];
                    $file['document_id'] = $inbox->register($file, $application, $r->user()->id);
                    DB::table('case_chat_attachments')->insert($file + ['message_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
                }
                return $id;
            });
        } catch (\Throwable $e) {
            foreach ($stored as $path)
                Storage::disk($disk)->delete($path);
            // Повтор запроса при параллельной отправке того же client_token.
            $same = DB::table('case_chat_messages')->where('author_id', $r->user()->id)->where('client_token', $d['client_token'])->first();
            if (!$same || (int) $same->application_id !== $application)
                throw $e;
            $id = $same->id;
        }
        $m = $this->chat->query($r->user(), $application)->where('case_chat_messages.id', $id)->first();
        return response()->json(['message' => $this->chat->serialize([$m], $r->user())[0]], 201);
    }
    public function read(Request $r, int $application)
    {
        $this->chat->access->application($r->user(), $application);
        $d = $r->validate(['message_ids' => 'required|array|max:100', 'message_ids.*' => 'required|integer|min:1']);
        $ids = $this->chat->query($r->user(), $application)->whereIn('case_chat_messages.id', $d['message_ids'])->pluck('case_chat_messages.id');
        DB::transaction(function () use ($ids, $r) {
            DB::table('case_chat_recipients')->where('user_id', $r->user()->id)->whereIn('message_id', $ids)
                ->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
            DB::table('case_chat_notifications')->where('user_id', $r->user()->id)->whereIn('message_id', $ids)
                ->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
        });
        return ['read_ids' => $ids->values(), 'summary' => $this->chat->summary($r->user())];
    }
    public function unread(Request $r, int $application, int $message)
    {
        $this->chat->access->application($r->user(), $application);
        abort_unless($this->chat->query($r->user(), $application)->where('case_chat_messages.id', $message)->exists(), 404);
        abort_unless(
            DB::table('case_chat_recipients')->where('message_id', $message)->where('user_id', $r->user()->id)->exists(),
            422,
            'Непрочитанным можно отметить адресованное вам сообщение.'
        );
        DB::transaction(function () use ($r, $message) {
            DB::table('case_chat_recipients')->where('message_id', $message)->where('user_id', $r->user()->id)
                ->update(['read_at' => null, 'updated_at' => now()]);
            DB::table('case_chat_notifications')->where('message_id', $message)->where('user_id', $r->user()->id)
                ->update(['read_at' => null, 'updated_at' => now()]);
        });
        return ['summary' => $this->chat->summary($r->user())];
    }
    public function summary(Request $r)
    {
        return $this->chat->summary($r->user());
    }
    public function notifications(Request $r)
    {
        $q = $this->chat->query($r->user())->join('case_chat_notifications as cn', 'cn.message_id', '=', 'case_chat_messages.id')
            ->where('cn.user_id', $r->user()->id)->whereNull('cn.read_at');
        $count = (clone $q)->count();
        $rows = $q->orderByDesc('cn.id')->limit(40)->select(
            'cn.id',
            'case_chat_messages.id as message_id',
            'case_chat_messages.application_id',
            'case_chat_messages.created_at'
        )->get();
        return ['notifications' => $rows, 'unread_count' => $count];
    }
    public function attachment(Request $r, int $attachment)
    {
        $f = DB::table('case_chat_attachments')->where('id', $attachment)->first();
        abort_unless($f, 404);
        $m = $this->chat->query($r->user())->where('case_chat_messages.id', $f->message_id)->first();
        abort_unless($m, 404);
        $this->chat->access->application($r->user(), (int) $m->application_id);
        abort_unless(Storage::disk($f->disk)->exists($f->path), 404);
        // Даже картинки отдаются attachment: исключаем inline HTML/SVG и публичные ссылки.
        return Storage::disk($f->disk)->download(
            $f->path,
            $f->original_name,
            ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']
        );
    }
}
