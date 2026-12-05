<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\MailAccount;
use App\Services\Mail\ImapMailService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('mail:sync-accounts', function (ImapMailService $imap) {
    $failed = false;
    foreach (MailAccount::where('is_active', true)->lazyById() as $account) {
        try {
            $count = $imap->sync($account);
            $this->info("Ящик #{$account->id}: обработано писем — {$count}");
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            $this->comment("Ящик #{$account->id} уже синхронизируется.");
        } catch (\Throwable) {
            $failed = true;
            $this->error("Не удалось синхронизировать ящик #{$account->id}.");
        }
    }

    return $failed ? 1 : 0;
})->purpose('Синхронизировать активные почтовые ящики');

Schedule::command('mail:sync-accounts')->everyFiveMinutes()->withoutOverlapping();
