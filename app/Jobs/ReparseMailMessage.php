<?php

namespace App\Jobs;

use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Services\Mail\MailParser;
use App\Services\Mail\MailParserAudit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ReparseMailMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 60;

    public function __construct(public int $messageId) {}

    public function handle(MailParser $parser, MailParserAudit $audit): void
    {
        $message = MailMessage::query()->find($this->messageId);
        if (!$message || $message->is_outgoing || $message->application_id) return;
        $account = MailAccount::query()->find($message->mail_account_id);
        if (!$account || !$account->is_active) return;
        $message->update(['parsed_at' => null, 'parser' => null, 'parse_error' => null]);
        try {
            $parser->parse($message, (int) $account->our_company_id);
        } catch (\Throwable $error) {
            $message->update(['parsed_at' => now(), 'parser' => 'error', 'parse_error' => $error->getMessage()]);
            $audit->record($message, (int) $account->our_company_id, 'error', 'error', null, $error->getMessage());
            throw $error;
        }
    }
}