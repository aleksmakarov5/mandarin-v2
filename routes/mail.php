<?php

use App\Http\Controllers\Api\Admin\MailAccountController;
use App\Http\Controllers\Api\MailMessageController;
use App\Http\Controllers\Api\MailContactController;
use App\Http\Middleware\EnsureIsSystemAdmin;
use App\Models\MailAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', EnsureIsSystemAdmin::class])->prefix('admin')->group(function () {
    Route::get('insurance-companies/{company}/mail-templates', [\App\Http\Controllers\Api\MailTemplateController::class, 'index'])->whereNumber('company');
    Route::post('insurance-companies/{company}/mail-templates', [\App\Http\Controllers\Api\MailTemplateController::class, 'save'])->whereNumber('company');
    Route::put('insurance-companies/{company}/mail-templates/{template}', [\App\Http\Controllers\Api\MailTemplateController::class, 'save'])->whereNumber('company')->whereNumber('template');
    Route::delete('insurance-companies/{company}/mail-templates/{template}', [\App\Http\Controllers\Api\MailTemplateController::class, 'destroy'])->whereNumber('company')->whereNumber('template');
    Route::get('mail-accounts', [MailAccountController::class, 'index']);
    Route::post('mail-accounts', [MailAccountController::class, 'store']);
    Route::put('mail-accounts/{account}', [MailAccountController::class, 'update']);
    Route::post('mail-accounts/{account}/test-imap', [\App\Http\Controllers\Api\Admin\MailConnectionTestController::class, 'imap']);
    Route::post('mail-accounts/{account}/test-smtp', [\App\Http\Controllers\Api\Admin\MailConnectionTestController::class, 'smtp']);
});

Route::middleware('auth:sanctum')->get('mail/accounts', function (Request $request) {
    abort_unless($request->user()->isSystemAdmin() || $request->user()->hasBackOfficeRole(), 403);

    $data = $request->validate(['application' => 'nullable|integer|min:1']);
    $query = MailAccount::visibleTo($request->user())->where('is_active', true);
    if (isset($data['application'])) {
        $application = \App\Models\Application::findOrFail($data['application']);
        \Illuminate\Support\Facades\Gate::authorize('viewCorrespondence', $application);
        $query->where('our_company_id', (int) $application->getRawOriginal('our_company'));
    }

    return ['data' => $query->orderBy('name')->get(['id', 'name', 'email', 'from_email', 'our_company_id'])];
});

Route::middleware('auth:sanctum')->prefix('mail')->group(function () {
    Route::get('summary', [MailMessageController::class, 'summary']);
    Route::get('applications/{application}/templates', [\App\Http\Controllers\Api\MailTemplateController::class, 'forApplication'])->whereNumber('application');
    Route::get('applications/{application}/contacts', [MailContactController::class, 'forApplication'])->whereNumber('application');
    Route::post('send', [\App\Http\Controllers\Api\MailSendController::class, 'store'])->middleware('throttle:5,1');
    Route::get('applications/{application}/documents', [\App\Http\Controllers\Api\MailSendController::class, 'documents'])->whereNumber('application');
    Route::get('accounts/{account}/contacts', [MailContactController::class, 'index'])->whereNumber('account');
    Route::post('accounts/{account}/contacts', [MailContactController::class, 'store'])->whereNumber('account');
    Route::put('accounts/{account}/contacts/{contact}', [MailContactController::class, 'update'])->whereNumber('account')->whereNumber('contact');
    Route::delete('accounts/{account}/contacts/{contact}', [MailContactController::class, 'destroy'])->whereNumber('account')->whereNumber('contact');
    Route::get('messages', [MailMessageController::class, 'index']);
    Route::post('search', [MailMessageController::class, 'searchRemote'])->middleware('throttle:3,1,mail-search:');
    Route::post('accounts/{account}/sync', [MailMessageController::class, 'sync'])->whereNumber('account')->middleware('throttle:6,1,mail-sync:');
    Route::get('accounts/{account}/sync/{token}', [MailMessageController::class, 'syncStatus'])->whereNumber('account')->whereUuid('token');
    Route::post('messages/{message}/attach', [MailMessageController::class, 'attach'])->whereNumber('message');
    Route::get('accounts/{account}/folders', [MailMessageController::class, 'folders'])->whereNumber('account');
    Route::get('messages/{message}', [MailMessageController::class, 'show'])->whereNumber('message');
    Route::get('messages/{message}/parse-attempts', [MailMessageController::class, 'parseAttempts'])->whereNumber('message');
    Route::post('messages/{message}/reparse', [MailMessageController::class, 'reparse'])->whereNumber('message');
    Route::get('messages/{message}/attachments/{attachment}', [MailMessageController::class, 'download'])->whereNumber('message')->whereNumber('attachment');
    Route::patch('messages/{message}/read', [MailMessageController::class, 'read'])->whereNumber('message');
});