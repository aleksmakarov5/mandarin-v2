<?php

namespace App\Services\Mail;

use App\Models\MailAccount;
use Symfony\Component\Mailer\SentMessage;
use Webklex\PHPIMAP\ClientManager;

class SentMailArchive
{
    public function save(MailAccount $account, SentMessage $message): void
    {
        $client = (new ClientManager())->make([
            'host' => $account->imap_host, 'port' => (int) $account->imap_port, 'encryption' => $account->imap_encryption,
            'validate_cert' => true, 'username' => $account->email,
            'password' => $account->password, 'protocol' => 'imap',
        ]);
        $client->connect();
        try {
            $folder = $client->getFolders(false)->first(fn ($folder) => !$folder->no_select && $folder->path === ($account->sent_folder ?: 'Sent'));
            if (!$folder) {
                throw new \RuntimeException('Sent folder is not available.');
            }
            $id = trim($message->getMessageId(), '<>');
            if ($folder->messages()->whereMessageId('<'.$id.'>')->search()->isEmpty()) {
                $folder->appendMessage($message->toString(), ['\\Seen']);
            }
        } finally {
            $client->disconnect();
        }
    }
}