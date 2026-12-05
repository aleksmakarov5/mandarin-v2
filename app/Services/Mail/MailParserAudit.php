<?php

namespace App\Services\Mail;

use App\Models\MailMessage;
use Illuminate\Support\Facades\DB;

final class MailParserAudit
{
    public function record(MailMessage $message, int $branchId, string $status, ?string $parser = null, ?int $applicationId = null, ?string $error = null, array $attributes = []): void
    {
        DB::table('mail_parse_attempts')->insert([
            'mail_message_id' => $message->id,
            'parser' => $parser,
            'status' => $status,
            'application_id' => $applicationId,
            'branch_id' => $branchId,
            'error' => $error,
            'attributes' => $attributes === [] ? null : json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}