<?php

namespace App\Services\Mail;

use App\Models\MailAccount;
use App\Models\MailMessage;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;

final class ImapMailService
{
    public function sync(MailAccount $account, int $limit = 20, bool $older = false, ?string $search = null, ?string $folderPath = null): int
    {
        return Cache::lock('mail-imap:'.$account->id, 900)->block(1,
            fn () => $this->syncAccount($account, $limit, $older, $search, $folderPath));
    }

    public function updateRead(MailAccount $account, MailMessage $message, bool $read): void
    {
        Cache::lock('mail-imap:'.$account->id, 900)->block(1, function () use ($account, $message, $read) {
            $client = $this->client($account);
            $client->connect();
            try {
                $folder = $client->getFolders(false)->first(fn ($folder) => !$folder->no_select && $folder->path === $message->folder);
                if (!$folder) {
                    throw new \RuntimeException('IMAP folder identity changed.');
                }
                $state = $client->openFolder($folder->path, true);
                if ((int) ($state['uidvalidity'] ?? 0) !== (int) $message->uid_validity) {
                    throw new \RuntimeException('IMAP folder identity changed.');
                }
                $remote = $folder->messages()->leaveUnread()->fetchBody(false)->getMessageByUid((int) $message->uid);
                if (!($read ? $remote->setFlag('Seen') : $remote->unsetFlag('Seen'))) {
                    throw new \RuntimeException('IMAP flag change was not confirmed.');
                }
                $message->update(['is_read' => $read]);
            } finally {
                $client->disconnect();
            }
        });
    }

    private function client(MailAccount $account): Client
    {
        return (new ClientManager())->make([
            'host' => $account->imap_host, 'port' => (int) $account->imap_port, 'encryption' => $account->imap_encryption,
            'validate_cert' => true,
            'username' => $account->email,
            'password' => $account->password,
            'protocol' => 'imap',
        ]);
    }

    private function syncAccount(MailAccount $account, int $limit, bool $older, ?string $search, ?string $folderPath): int
    {
        $client = $this->client($account);
        $client->connect();
        $saved = 0;

        try {
        foreach ($client->getFolders(false) as $folder) {
            $targetFolder = $folderPath ?: 'INBOX';
            if ($folder->no_select || $folder->path !== $targetFolder) {
                continue;
            }
            $select = $client->openFolder($folder->path);
            $validity = (int) ($select['uidvalidity'] ?? 0);
            // SELECT возвращает EXISTS, а не MESSAGES. На некоторых IMAP
            // серверах Webklex также нормализует это поле как messages.
            $messageCount = (int) ($select['exists'] ?? $select['messages'] ?? 0);
            if ($messageCount <= 0) continue;
            if ($validity <= 0) {
                throw new \RuntimeException('Почтовый сервер не вернул UIDVALIDITY папки.');
            }
            $connection = $client->getConnection();
            $mode = \Webklex\PHPIMAP\IMAP::ST_MSGN;
            $batch = max(1, min($limit, 20));
            if ($search === null) {
                $cursor = $older ? MailMessage::where('mail_account_id', $account->id)
                    ->where('folder', $folder->path)->where('uid_validity', $validity)
                    ->whereNotNull('internet_message_id')->where('uid', '>', 0)->min('uid') : null;
                $end = $messageCount;
                if ($cursor !== null) {
                    $end = self::olderBoundary($messageCount, (int) $cursor, function (int $number) use ($client): int {
                        return $this->fetchUidMap($client, [$number])[$number] ?? 0;
                    });
                }
                if ($end === 0) continue;
                $ids = range(max(1, $end - $batch + 1), $end);
            } else {
                $cursor = null;
                $mode = \Webklex\PHPIMAP\IMAP::ST_UID;
                $ids = $folder->messages()->setSequence($mode)->whereText($search)->search()
                    ->map(fn ($uid) => (int) $uid)->filter(fn ($uid) => $uid > 0)->sortDesc()->take($batch)->values()->all();
            }
            if (!$ids) continue;
            $rows = $connection->fetch(['UID', 'FLAGS', 'RFC822.HEADER'], $ids, null, $mode)->setCanBeEmpty(true)->validatedData();

            foreach ($rows as $number => $fields) {
                $uid = (int) ($fields['UID'] ?? 0);
                if ($uid <= 0 || !in_array((int) $number, $ids, true) || ($cursor !== null && $uid >= $cursor) || !is_string($fields['RFC822.HEADER'] ?? null)) {
                    continue;
                }
                $header = new \Webklex\PHPIMAP\Header($fields['RFC822.HEADER'], $client->getConfig());
                $internetId = trim((string) $header->get('message_id'), "<> \t\r\n");
                $sentFolder = $folder->path === ($account->sent_folder ?: 'Sent');
                $item = MailMessage::firstOrNew([
                    'mail_account_id' => $account->id,
                    'folder' => $folder->path,
                    'uid_validity' => $validity,
                    'uid' => $uid,
                ]);
                if ($item->exists && !$item->internet_message_id && $internetId !== '' && strlen($internetId) <= 255) {
                    $identity = $item->getAttributes();
                    $released = MailMessage::query()->whereKey($item->id)->whereNull('internet_message_id')
                        ->where('uid', $uid)->where('uid_validity', $validity)
                        ->update(['uid' => null, 'uid_validity' => null]);
                    if (!$released) continue;
                    $item = new MailMessage(array_intersect_key($identity, array_flip(['mail_account_id', 'folder', 'uid_validity', 'uid'])));
                }
                if ($item->exists && $item->internet_message_id !== $internetId) {
                    // Старые записи могли хранить sequence number вместо UID.
                    // Не присваиваем им идентификатор другого письма.
                    continue;
                }
                if (!$item->exists && $sentFolder && $internetId !== '' && strlen($internetId) <= 255) {
                    $local = MailMessage::where('mail_account_id', $account->id)->where('is_outgoing', true)
                        ->whereNull('uid')->where('internet_message_id', $internetId)->first();
                    if ($local) {
                        $local->update(['uid' => $uid, 'uid_validity' => $validity, 'folder' => $folder->path, 'remote_saved' => true]);
                        $saved++;
                        continue;
                    }
                }

                $item->fill([
                    'internet_message_id' => $internetId !== '' && strlen($internetId) <= 255 ? $internetId : null,
                    'subject' => mb_substr($this->decodeHeader((string) $header->get('subject')), 0, 1000),
                    'sender' => $this->decodeHeader((string) $header->get('from')),
                    'recipients' => $this->decodeHeader((string) $header->get('to')),
                    // Первичная синхронизация забирает только заголовки и флаги.
                    // Тело и вложения не запрашиваем: на ящике с 41k писем
                    // это гарантированно приводит к таймауту HTTP/worker.
                    'body_text' => $item->body_text,
                    'is_read' => in_array('\\seen', array_map('strtolower', (array) ($fields['FLAGS'] ?? [])), true),
                    'is_outgoing' => $sentFolder || $item->is_outgoing || $this->isOutgoing((string) $header->get('from'), $account->from_email ?: $account->email),
                    'message_date' => $this->messageDate($header->get('date')),
                ])->save();
                if (!$item->application_id && $item->body_text !== null) {
                    try {
                        app(MailParser::class)->parse($item, $account->our_company_id);
                    } catch (\Throwable $error) {
                        $item->update(['parse_error' => $error->getMessage(), 'parsed_at' => now(), 'parser' => 'error']);
                        app(MailParserAudit::class)->record(
                            $item,
                            (int) $account->our_company_id,
                            'error',
                            'error',
                            null,
                            $error->getMessage()
                        );
                    }
                }
                $saved++;
            }
        }

        } finally {
            $client->disconnect();
        }

        return $saved;
    }

    public static function olderBoundary(int $count, int $cursor, callable $uidAt): int
    {
        $low = 1;
        $high = $count;
        while ($low <= $high) {
            $mid = intdiv($low + $high, 2);
            $uid = $uidAt($mid);
            if ($uid <= 0) throw new \RuntimeException('Диапазон IMAP изменился; повторите догрузку.');
            if ($uid < $cursor) $low = $mid + 1;
            else $high = $mid - 1;
        }
        return $high;
    }

    private function fetchUidMap($client, array $sequenceIds): array
    {
        if ($sequenceIds === []) return [];
        $raw = $client->getConnection()->fetch(
            ['UID'],
            $sequenceIds,
            null,
            \Webklex\PHPIMAP\IMAP::ST_MSGN
        )->validatedData();
        $map = [];
        foreach ((array) $raw as $key => $fields) {
            if (is_scalar($fields) && ctype_digit((string) $fields) && (int) $fields > 0) {
                $map[(int) $key] = (int) $fields;
                continue;
            }
            if (is_array($fields)) {
                $position = array_search('UID', $fields, true);
                if ($position !== false && isset($fields[$position + 1])) {
                    $map[(int) $key] = (int) $fields[$position + 1];
                }
            }
        }
        return $map;
    }

    private function isOutgoing(string $from, string $email): bool
    {
        return str_contains(mb_strtolower($from), mb_strtolower($email));
    }

    private function messageDate(mixed $date): ?Carbon
    {
        if (!$date) return null;
        try { return Carbon::parse((string) $date); } catch (\Throwable) { return null; }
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
}