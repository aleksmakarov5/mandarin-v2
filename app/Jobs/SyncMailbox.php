<?php

namespace App\Jobs;

use App\Models\MailAccount;
use App\Models\User;
use App\Services\Mail\ImapMailService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class SyncMailbox implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 240;

    public function __construct(public int $account, public int $user, public string $token, public bool $older, public ?string $folder) {}

    public function key(): string
    {
        return 'mail-sync-result:'.$this->account.':'.$this->user.':'.$this->token;
    }

    public function handle(ImapMailService $imap): void
    {
        // Queue worker должен иметь собственный timeout, а не 30-секундный
        // max_execution_time веб-запроса.
        if (PHP_SAPI === 'cli') {
            set_time_limit(0);
            // Webklex строит структуру MIME даже для некоторых заголовков.
            // Не ограничиваем worker общим веб-лимитом 128 МиБ: большие
            // письма разбираются позднее, при открытии конкретного письма.
            ini_set('memory_limit', '512M');
        }
        Cache::put($this->key(), ['status' => 'processing'], 900);
        $user = User::findOrFail($this->user);
        $account = MailAccount::visibleTo($user)->where('is_active', true)->findOrFail($this->account);
        try {
            $saved = $imap->sync($account, 5, $this->older, null, $this->folder);
            Cache::put($this->key(), ['status' => 'done', 'saved' => $saved], 900);
        } catch (LockTimeoutException) {
            Cache::put($this->key(), ['status' => 'failed', 'message' => 'Ящик уже синхронизируется или ещё не истекла блокировка после тайм-аута. Повторите позже.'], 900);
        } catch (Throwable $error) {
            Cache::put($this->key(), ['status' => 'failed', 'message' => 'Ошибка синхронизации: '.$error->getMessage()], 900);
            throw $error;
        }
    }

    public function failed(?Throwable $error): void
    {
        Cache::put($this->key(), ['status' => 'failed', 'message' => 'Не удалось загрузить письма. Проверьте журнал Laravel.'], 900);
    }
}