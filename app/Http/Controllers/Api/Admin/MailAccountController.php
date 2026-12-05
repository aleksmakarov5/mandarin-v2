<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\MailAccount;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MailAccountController extends Controller
{
    public function index()
    {
        return ['data' => MailAccount::orderBy('name')->get()];
    }

    public function store(Request $request)
    {
        return response()->json(['data' => MailAccount::create($this->validated($request))], 201);
    }

    public function update(Request $request, MailAccount $account)
    {
        $account->update($this->validated($request, $account));

        return ['data' => $account->fresh()];
    }

    private function validated(Request $request, ?MailAccount $account = null): array
    {
        $data = $request->validate([
            'our_company_id' => ['required', 'integer', 'exists:our_companies,id'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('mail_accounts')->ignore($account?->id)],
            'password' => [$account ? 'nullable' : 'required', 'string', 'max:4096'],
            'is_active' => ['required', 'boolean'],
            'from_email' => ['nullable', 'email:rfc', 'max:255'],
            'sent_folder' => ['required', 'string', 'max:255'],
            'imap_host' => ['required', 'string', 'max:255'], 'imap_port' => ['required','integer','between:1,65535'], 'imap_encryption' => ['required','in:ssl,tls,starttls,notls'],
            'smtp_host' => ['required', 'string', 'max:255'], 'smtp_port' => ['required','integer','between:1,65535'], 'smtp_encryption' => ['required','in:ssl,tls,starttls,notls'],
        ]);

        if ($account && empty($data['password'])) {
            unset($data['password']);
        }

        return $data;
    }
}