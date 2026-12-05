<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\DocumentFile;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Services\Mail\SmtpMailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Email;

class MailSendController extends Controller
{
    private function files(int $applicationId)
    {
        return DocumentFile::query()->with('document.type')
            ->whereHas('document', fn ($q) => $q->where('application_id', $applicationId)
                ->where('visibility_scope', 'internal')->where('is_archived', false)->where('lifecycle_status', 'active'))
            ->where('is_current', true)->where('processing_status', 'ready')
            ->whereIn('file_role', ['original', 'archive', 'generated_pdf', 'generated_docx', 'generated_xlsx']);
    }

    public function documents(int $application)
    {
        $case = Application::findOrFail($application);
        Gate::authorize('viewCorrespondence', $case);
        Gate::authorize('viewDocuments', $case);
        return ['data' => $this->files($application)->get()->filter(fn ($file) => Gate::allows('view', $file->document))->map(fn ($file) => [
            'id' => $file->id, 'name' => $file->original_name, 'size' => $file->file_size,
            'type' => $file->document->type?->name ?? 'Нераспределённые',
            'document_type_id' => $file->document->document_type_id,
        ])->values()];
    }

    public function store(Request $request, SmtpMailService $smtp)
    {
        $data = $request->validate([
            'account' => 'required|integer|min:1',
            'application_id' => 'nullable|integer|min:1',
            'to' => 'required|array|min:1|max:10',
            'to.*' => 'required|email:rfc|distinct|max:255',
            'subject' => ['required', 'string', 'max:1000', 'not_regex:/[\r\n]/'],
            'body' => 'required|string|max:100000',
            'document_files' => 'sometimes|array|max:20',
            'document_files.*' => 'integer|min:1|distinct',
            'files' => 'sometimes|array|max:20',
            'files.*' => 'file|max:20480',
        ]);
        $account = MailAccount::visibleTo($request->user())->where('is_active', true)->findOrFail($data['account']);
        if (!empty($data['application_id'])) {
            $application = Application::findOrFail($data['application_id']);
            Gate::authorize('viewCorrespondence', $application);
            abort_unless((int) $application->getRawOriginal('our_company') === (int) $account->our_company_id, 422, 'Выберите ящик филиала дела.');
        }
        $email = (new Email())->from($account->from_email ?: $account->email)->to(...$data['to'])->subject($data['subject'])->text($data['body']);
        $attachments = [];
        $total = 0;
        if (!empty($data['document_files'])) {
            abort_unless(isset($application), 422, 'Укажите дело для выбора документов.');
            Gate::authorize('viewDocuments', $application);
            $files = $this->files($application->id)->whereIn('id', $data['document_files'])->get();
            abort_unless($files->count() === count($data['document_files']), 422, 'Некоторые документы недоступны.');
            foreach ($files as $file) {
                Gate::authorize('view', $file->document);
                $disk = Storage::disk($file->storage_disk);
                abort_unless($disk->exists($file->storage_path), 422, 'Файл документа отсутствует.');
                $total += $disk->size($file->storage_path);
                abort_if($total > 20 * 1024 * 1024, 422, 'Общий размер вложений превышает 20 МиБ.');
                $attachments[] = [$file->original_name, $disk->get($file->storage_path)];
            }
        }
        foreach ($request->file('files', []) as $file) {
            $total += $file->getSize();
            abort_if($total > 20 * 1024 * 1024, 422, 'Общий размер вложений превышает 20 МиБ.');
            $attachments[] = [$file->getClientOriginalName(), $file->get()];
        }
        foreach ($attachments as [$name, $bytes]) {
            $email->attach($bytes, $name, 'application/octet-stream');
        }
        try {
            $sent = $smtp->send($account, $email);
        } catch (\Throwable) {
            abort(502, 'Не удалось подтвердить отправку. Проверьте исходящие на сервере перед повтором.');
        }
        $message = MailMessage::create([
            'mail_account_id' => $account->id,
            'application_id' => $data['application_id'] ?? null,
            'folder' => $account->sent_folder ?: 'Sent',
            'internet_message_id' => trim($sent->getMessageId(), '<>'),
            'remote_saved' => false,
            'subject' => $data['subject'],
            'sender' => $account->from_email ?: $account->email,
            'recipients' => implode(', ', $data['to']),
            'body_text' => $data['body'],
            'is_read' => true,
            'is_outgoing' => true,
            'message_date' => now(),
        ]);
        app(\App\Services\Mail\MailAttachments::class)->store($message, array_map(fn ($file) => new class($file) {
            public function __construct(private array $file) {}
            public function getName(): string { return $this->file[0]; }
            public function getContent(): string { return $this->file[1]; }
        }, $attachments));
        try {
            app(\App\Services\Mail\SentMailArchive::class)->save($account, $sent);
            $message->update(['remote_saved' => true]);
        } catch (\Throwable) {
            return response()->json(['data' => $message, 'warning' => 'Письмо отправлено, но сохранение на Яндексе не подтверждено. Не отправляйте письмо повторно.'], 201);
        }
        return response()->json(['data' => $message], 201);
    }
}