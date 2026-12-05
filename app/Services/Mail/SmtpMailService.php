<?php

namespace App\Services\Mail;

use App\Models\MailAccount;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;

class SmtpMailService
{
    public function send(MailAccount $account, Email $email): \Symfony\Component\Mailer\SentMessage
    {
        $transport = new EsmtpTransport($account->smtp_host, (int) $account->smtp_port, in_array($account->smtp_encryption, ['ssl','tls','starttls'], true));
        $transport->setRequireTls(in_array($account->smtp_encryption, ['tls','starttls'], true));
        $transport->setUsername($account->email);
        $transport->setPassword($account->password);
        try {
            return $transport->send($email) ?? throw new \RuntimeException('SMTP did not confirm sending.');
        } finally {
            $transport->stop();
        }
    }
}