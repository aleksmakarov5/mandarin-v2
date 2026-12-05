<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\MailAccount;
use App\Models\MailMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Services\Mail\ImapMailService;

class MailMessageController extends Controller
{
    public function summary(Request $request): array
    {
        $user = $request->user();
        abort_unless($user->isSystemAdmin() || $user->hasBackOfficeRole(), 403);

        $unread = MailMessage::visibleTo($user)->where('is_read', false)->where('is_outgoing', false);
        $assigned = (clone $unread)->join('mail_accounts', 'mail_accounts.id', '=', 'mail_messages.mail_account_id')
            ->join('applications', 'applications.id', '=', 'mail_messages.application_id')
            ->whereColumn('applications.our_company', 'mail_accounts.our_company_id')
            ->where(fn ($query) => $query->where('applications.id_MRK', $user->id)
                ->orWhere('applications.id_mentor', $user->id));

        return [
            'total' => $unread->count(),
            'by_case' => (object) (clone $assigned)->groupBy('mail_messages.application_id')
                ->selectRaw('mail_messages.application_id, COUNT(*) AS unread')->pluck('unread', 'application_id')->all(),
            'notifications' => $assigned->orderByDesc('mail_messages.id')->limit(20)
                ->get(['mail_messages.id', 'mail_messages.application_id', 'mail_messages.subject']),
        ];
    }

    public function sync(Request $request, int $account)
    {
        $mailAccount = MailAccount::visibleTo($request->user())->findOrFail($account);
        abort_unless($mailAccount->is_active, 422, 'Почтовый ящик отключён.');

        $data = $request->validate(['older' => 'sometimes|boolean', 'folder' => 'nullable|string|max:255']);
        $token = (string) \Illuminate\Support\Str::uuid();
        $job = new \App\Jobs\SyncMailbox($account, $request->user()->id, $token, $data['older'] ?? false, $data['folder'] ?? null);
        \Illuminate\Support\Facades\Cache::put($job->key(), ['status' => 'queued'], 900);
        \Illuminate\Support\Facades\Bus::dispatch($job->onConnection('database')->onQueue('mail'));
        return response()->json(['token' => $token], 202);
    }

    public function syncStatus(Request $request, int $account, string $token)
    {
        MailAccount::visibleTo($request->user())->findOrFail($account);
        $job = new \App\Jobs\SyncMailbox($account, $request->user()->id, $token, false, null);
        $state = \Illuminate\Support\Facades\Cache::get($job->key());
        abort_unless($state, 404);
        return $state;
    }

    public function searchRemote(Request $request, ImapMailService $imap)
    {
        abort_unless($request->user()->isSystemAdmin() || $request->user()->hasBackOfficeRole(), 403);
        $data = $request->validate(['search' => ['required', 'string', 'max:200', 'not_regex:/[\x00-\x1f\x7f"\\\\]/u']]);
        $saved = 0;
        $failed = 0;
        foreach (MailAccount::visibleTo($request->user())->where('is_active', true)->cursor() as $account) {
            try {
                $saved += $imap->sync($account, 100, false, $data['search']);
            } catch (\Throwable) {
                $failed++;
            }
        }
        return ['saved' => $saved, 'failed_accounts' => $failed];
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->isSystemAdmin() || $request->user()->hasBackOfficeRole(), 403);
        $data = $request->validate(['account' => 'nullable|integer|min:1', 'application' => 'nullable|integer|min:1', 'folder' => 'nullable|string|max:255', 'search' => 'nullable|string|max:200']);
        $query = MailMessage::visibleTo($request->user());
        if (isset($data['account'])) {
            $query->where('mail_account_id', $data['account']);
        }
        if (isset($data['application'])) {
            Gate::authorize('viewCorrespondence', Application::findOrFail($data['application']));
            $query->where('application_id', $data['application']);
        }
        if (isset($data['folder'])) {
            $query->where('folder', $data['folder']);
        }
        if (!empty($data['search'])) {
            $term = '%'.$data['search'].'%';
            $query->where(fn ($q) => $q->where('subject', 'like', $term)->orWhere('sender', 'like', $term)->orWhere('recipients', 'like', $term)->orWhere('body_text', 'like', $term));
        }
        $page = $query->orderByDesc('message_date')->orderByDesc('id')->paginate(100, ['id', 'mail_account_id', 'application_id', 'folder', 'subject', 'sender', 'recipients', 'is_read', 'is_outgoing', 'message_date']);
        $page->getCollection()->transform(function ($item) {
            $item->subject = $this->decodeHeader((string) $item->subject);
            $item->sender = $this->decodeHeader((string) $item->sender);
            $item->recipients = $this->decodeHeader((string) $item->recipients);
            return $item;
        });
        return $page;
    }

    public function folders(Request $request, int $account)
    {
        MailAccount::visibleTo($request->user())->findOrFail($account);
        return ['data' => MailMessage::where('mail_account_id', $account)->distinct()->orderBy('folder')->pluck('folder')];
    }

    public function show(Request $request, int $message)
    {
        $item = MailMessage::visibleTo($request->user())->findOrFail($message);
        $hasBody = $item->body_text !== null;
        if (!$hasBody) {
            try {
                app(\App\Services\Mail\MailContentService::class)->hydrate($item);
                $item->refresh();
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
                throw $error;
            } catch (\Throwable) {
                abort(502, 'Не удалось загрузить содержимое письма с сервера.');
            }
        }
        $item->subject = $this->decodeHeader((string) $item->subject);
        $item->sender = $this->decodeHeader((string) $item->sender);
        $item->recipients = $this->decodeHeader((string) $item->recipients);
        $item->body_text = $this->cleanBody((string) ($item->body_text ?? ''));
        $item->setAttribute('attachments', \Illuminate\Support\Facades\DB::table('mail_attachments')->where('mail_message_id', $item->id)->get(['id', 'name', 'size', 'mime']));
        $item->setAttribute('parse_status', $item->parsed_at ? ($item->application_id ? 'matched' : 'unmatched') : 'pending');
        return ['data' => $item];
    }

    private function decodeHeader(string $value): string
    {
        if ($value === '') return '';
        $decoded = function_exists('iconv_mime_decode')
            ? @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8')
            : false;
        if (is_string($decoded) && $decoded !== '') return $decoded;
        $fallback = @mb_decode_mimeheader($value);
        return is_string($fallback) && $fallback !== '' ? $fallback : $value;
    }

    private function cleanBody(string $body): string
    {
        $body = preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $body) ?? $body;
        $body = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $body) ?? $body;
        // Некоторые письма отдают CSS уже как plain text без тегов <style>.
        $body = preg_replace('/@font-face\s*\{.*?\}/is', '', $body) ?? $body;
        $body = preg_replace('/(?:#[\w-]+|\.[\w-]+|[a-z][\w-]*)\s*\{[^{}]*\}/is', '', $body) ?? $body;
        $body = preg_replace('/(?:mso-|text-|font-|padding|margin|color|background|display|line-height|width|height)\s*:[^;{}]+;?/i', '', $body) ?? $body;
        return trim(html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function parseAttempts(Request $request, int $message)
    {
        $item = MailMessage::visibleTo($request->user())->findOrFail($message);
        return ['data' => \Illuminate\Support\Facades\DB::table('mail_parse_attempts')->where('mail_message_id', $item->id)->orderByDesc('id')->limit(20)->get()];
    }

    public function reparse(Request $request, int $message)
    {
        $item = MailMessage::visibleTo($request->user())->findOrFail($message);
        $account = MailAccount::visibleTo($request->user())->findOrFail($item->mail_account_id);
        abort_unless($account->is_active, 422, 'Почтовый ящик отключён.');
        abort_if($item->is_outgoing || $item->application_id, 422, 'Это письмо уже обработано или является исходящим.');
        \App\Jobs\ReparseMailMessage::dispatch($item->id)->onQueue('default');
        return response()->json(['queued' => true, 'message_id' => $item->id], 202);
    }

    public function download(Request $request, int $message, int $attachment)
    {
        $item = MailMessage::visibleTo($request->user())->findOrFail($message);
        $file = \Illuminate\Support\Facades\DB::table('mail_attachments')->where('mail_message_id', $item->id)->where('id', $attachment)->first();
        abort_unless($file, 404);
        return \Illuminate\Support\Facades\Storage::disk('local')->download($file->path, $file->name, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function read(Request $request, int $message, ImapMailService $imap)
    {
        $data = $request->validate(['is_read' => 'required|boolean']);
        $item = MailMessage::visibleTo($request->user())->findOrFail($message);
        $account = MailAccount::visibleTo($request->user())->findOrFail($item->mail_account_id);
        if ($item->uid && $item->uid_validity && $account->is_active) {
            try {
                $imap->updateRead($account, $item, (bool) $data['is_read']);
            } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
                abort(409, 'Ящик синхронизируется. Повторите действие позже.');
            } catch (\Throwable) {
                abort(502, 'Не удалось подтвердить изменение прочитанности на почтовом сервере.');
            }
        } else {
            $item->update($data);
        }
        return $this->show($request, $message);
    }

    public function attach(Request $request, int $message)
    {
        $data = $request->validate(['application_id' => 'required|integer|min:1']);
        $item = MailMessage::visibleTo($request->user())->findOrFail($message);
        $application = Application::findOrFail($data['application_id']);
        Gate::authorize('viewCorrespondence', $application);
        $account = MailAccount::visibleTo($request->user())->findOrFail($item->mail_account_id);
        abort_unless((int) $application->getRawOriginal('our_company') === (int) $account->our_company_id, 422, 'Дело принадлежит другому филиалу.');
        abort_if($item->application_id !== null && (int) $item->application_id !== (int) $application->id, 409, 'Письмо уже привязано.');
        $item->update(['application_id' => $application->id]);
        app(\App\Services\Mail\MailAttachments::class)->publish($item);
        return $this->show($request, $message);
    }
}