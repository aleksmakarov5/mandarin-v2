<?php

namespace App\Services\Mail;

use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\DocumentType;
use App\Models\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class MailAttachments
{
    public function store(MailMessage $message, iterable $attachments): void
    {
        $position = 0;
        foreach ($attachments as $attachment) {
            $position++;
            $bytes = $attachment->getContent();
            $hash = hash('sha256', $bytes);
            $name = mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', '', basename(str_replace('\\', '/', (string) $attachment->getName()))) ?: 'attachment', 0, 255);
            $path = 'mail-attachments/'.$message->id.'/'.$position.'-'.$hash;
            if (!Storage::disk('local')->put($path, $bytes)) {
                throw new RuntimeException('Не удалось сохранить вложение письма.');
            }
            DB::table('mail_attachments')->insertOrIgnore([
                'mail_message_id' => $message->id,
                'position' => $position,
                'name' => $name,
                'path' => $path,
                'mime' => (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream',
                'size' => strlen($bytes),
                'sha256' => $hash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function publish(MailMessage $message): void
    {
        if (!$message->application_id || $message->is_outgoing) return;

        DB::transaction(function () use ($message) {
            $message = MailMessage::query()->lockForUpdate()->findOrFail($message->id);
            if (!$message->application_id || $message->is_outgoing) return;
            $account = \App\Models\MailAccount::findOrFail($message->mail_account_id);
            $application = \App\Models\Application::findOrFail($message->application_id);
            if ((int) $application->getRawOriginal('our_company') !== (int) $account->our_company_id) {
                throw new RuntimeException('Филиал дела не соответствует почтовому ящику.');
            }
            $attachments = DB::table('mail_attachments')->where('mail_message_id', $message->id)->whereNull('document_id')->lockForUpdate()->get();
            if ($attachments->isEmpty()) return;
            $type = DocumentType::where('code', 'incoming_other')->where('category', 'incoming')->firstOrFail();
            foreach ($attachments as $attachment) {
                $document = Document::create([
                    'application_id' => $message->application_id,
                    'document_type_id' => $type->id,
                    'title' => $attachment->name,
                    'source_type' => 'email',
                    'source_message_id' => $message->id,
                    'visibility_scope' => 'internal',
                    'lifecycle_status' => 'active',
                    'document_date' => $message->message_date?->toDateString(),
                ]);
                $path = 'mail-documents/'.$document->id.'/'.Str::uuid();
                if (!Storage::disk('local')->copy($attachment->path, $path)) throw new RuntimeException('Не удалось скопировать вложение в документы.');
                DocumentFile::create([
                    'document_id' => $document->id,
                    'original_name' => $attachment->name,
                    'storage_disk' => 'local',
                    'storage_path' => $path,
                    'extension' => mb_substr(strtolower(pathinfo($attachment->name, PATHINFO_EXTENSION)), 0, 30),
                    'mime_type' => $attachment->mime,
                    'file_size' => $attachment->size,
                    'sha256' => $attachment->sha256,
                    'file_role' => 'original',
                    'processing_status' => 'ready',
                    'is_current' => true,
                ]);
                DB::table('mail_attachments')->where('id', $attachment->id)->update(['document_id' => $document->id, 'updated_at' => now()]);
            }
        });
    }
}