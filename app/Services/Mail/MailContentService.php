<?php

namespace App\Services\Mail;

use App\Models\MailAccount;
use App\Models\MailMessage;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\IMAP;
use Webklex\PHPIMAP\Header;
use Webklex\PHPIMAP\Message;

final class MailContentService
{
    private const MAX_MESSAGE_BYTES = 2 * 1024 * 1024;

    public function hydrate(MailMessage $message): void
    {
        $account = MailAccount::findOrFail($message->mail_account_id);
        abort_unless($account->is_active && (int) $message->uid > 0 && (int) $message->uid_validity > 0 && $message->internet_message_id, 409,
            'Не удалось подтвердить идентификатор письма. Обновите папку или откройте письмо на почтовом сервере.');
        Cache::lock('mail-imap:'.$account->id, 900)->block(1, function () use ($account, $message) {
            $client = (new ClientManager())->make(['host'=>$account->imap_host,'port'=>(int)$account->imap_port,'encryption'=>$account->imap_encryption,'validate_cert'=>true,'username'=>$account->email,'password'=>$account->password,'protocol'=>'imap']);
            $client->connect();
            try {
                $folder = $client->getFolders(false)->first(fn ($f) => !$f->no_select && $f->path === $message->folder);
                abort_unless($folder, 404);
                $connection = $client->getConnection();
                $state = $connection->examineFolder($folder->path)->validatedData();
                abort_unless((int) ($state['uidvalidity'] ?? 0) === (int) $message->uid_validity, 409, 'Папка изменилась на сервере. Обновите список писем.');
                $uid = (int) $message->uid;
                $sizes = $connection->sizes([$uid], IMAP::ST_UID)->setCanBeEmpty(true)->validatedData();
                self::checkSize($sizes[$uid] ?? null);
                $rows = $connection->fetch(['UID', 'BODY.PEEK[]'], [$uid], null, IMAP::ST_UID)->setCanBeEmpty(true)->validatedData();
                $raw = $rows[$uid]['BODY[]'] ?? null;
                abort_unless(is_string($raw) && (int) ($rows[$uid]['UID'] ?? 0) === $uid, 409, 'Письмо больше недоступно на сервере.');
                self::checkSize(strlen($raw));
                $separator = strpos($raw, "\r\n\r\n");
                abort_if($separator === false, 409, 'Сервер вернул неполное письмо.');
                $header = new Header(substr($raw, 0, $separator), $client->getConfig());
                abort_unless(trim((string) $header->get('message_id'), "<> \t\r\n") === $message->internet_message_id, 409, 'Письмо на сервере не совпадает с локальной записью.');
                $remote = Message::fromString($raw, $client->getConfig());
                $body = $remote->getTextBody() ?: $remote->getHTMLBody();
                $body = preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $body) ?? $body;
                $body = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $body) ?? $body;
                $body = preg_replace('/@font-face\s*\{.*?\}/is', '', $body) ?? $body;
                $body = preg_replace('/(?:#[\w-]+|\.[\w-]+|[a-z][\w-]*)\s*\{[^{}]*\}/is', '', $body) ?? $body;
                $body = preg_replace('/(?:mso-|text-|font-|padding|margin|color|background|display|line-height|width|height)\s*:[^;{}]+;?/i', '', $body) ?? $body;
                $message->update(['body_text' => trim(html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8'))]);
                app(MailAttachments::class)->store($message, $remote->getAttachments());
                app(MailAttachments::class)->publish($message);
            } finally { $client->disconnect(); }
        });
    }

    public static function checkSize(mixed $bytes): void
    {
        if (filter_var($bytes, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new HttpException(409, 'Не удалось определить размер письма на сервере.');
        }
        if ((int) $bytes > self::MAX_MESSAGE_BYTES) {
            throw new HttpException(413, 'Письмо превышает лимит предпросмотра CRM (2 МиБ). Откройте его в веб-почте.');
        }
    }
}