<?php
namespace App\Http\Controllers\Api\Admin;
use App\Http\Controllers\Controller;
use App\Models\MailAccount;
use App\Services\Mail\ImapMailService;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Illuminate\Http\Request;
use Webklex\PHPIMAP\ClientManager;
class MailConnectionTestController extends Controller
{
    public function imap(Request $request, MailAccount $account)
    {
        try { $client=(new ClientManager())->make(['host'=>$account->imap_host,'port'=>(int)$account->imap_port,'encryption'=>$account->imap_encryption,'validate_cert'=>true,'username'=>$account->email,'password'=>$account->password,'protocol'=>'imap']); $client->connect(); $folders=$client->getFolders(false)->count(); $client->disconnect(); return ['ok'=>true,'folders'=>$folders]; }
        catch (\Throwable $e) { abort(502, 'IMAP: '.$e->getMessage()); }
    }
    public function smtp(Request $request, MailAccount $account)
    {
        try { $transport=new EsmtpTransport($account->smtp_host,(int)$account->smtp_port,in_array($account->smtp_encryption,['ssl','tls','starttls'],true)); $transport->setRequireTls(in_array($account->smtp_encryption,['tls','starttls'],true)); $transport->setUsername($account->email); $transport->setPassword($account->password); $transport->start(); $transport->stop(); return ['ok'=>true]; }
        catch (\Throwable $e) { abort(502, 'SMTP: '.$e->getMessage()); }
    }
}