<?php

namespace Database\Seeders;

use App\Models\MailAccount;
use App\Models\MailMessage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MailDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            throw new \RuntimeException('Demo mail data is only available in local/testing.');
        }
        $branch = DB::table('our_companies')->orderBy('id')->value('id');
        if (!$branch) throw new \RuntimeException('Create a test branch first.');
        DB::transaction(function () use ($branch) {
            $account = MailAccount::firstOrCreate(['email' => 'demo@example.invalid'], [
                'name' => 'Демонстрационная почта (без подключения)', 'our_company_id' => $branch,
                'password' => Str::random(64), 'is_active' => false,
            ]);
            foreach (['INBOX', 'Sent'] as $folder) {
                MailMessage::firstOrCreate(['mail_account_id' => $account->id, 'folder' => $folder, 'uid_validity' => 1, 'uid' => 1], [
                    'subject' => 'Демонстрационное письмо '.$folder,
                    'sender' => $folder === 'Sent' ? $account->email : 'insurance@example.invalid',
                    'recipients' => $folder === 'Sent' ? 'insurance@example.invalid' : $account->email,
                    'body_text' => 'Тестовое письмо без реальных персональных данных.',
                    'message_date' => now(), 'is_read' => false, 'is_outgoing' => $folder === 'Sent',
                ]);
            }
        });
    }
}