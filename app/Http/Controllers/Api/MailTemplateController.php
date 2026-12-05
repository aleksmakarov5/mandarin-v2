<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\InsuranceCompany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MailTemplateController extends Controller
{
    public function index(int $company)
    {
        InsuranceCompany::findOrFail($company);
        return ['data' => DB::table('mail_templates')->where('insurance_company_id', $company)->orderBy('name')->get(),
            'types' => DB::table('document_types')->where('is_active', true)->orderBy('name')->get(['id', 'name'])];
    }

    public function save(Request $request, int $company, ?int $template = null)
    {
        InsuranceCompany::findOrFail($company);
        $query = DB::table('mail_templates')->where('insurance_company_id', $company);
        if ($template !== null) abort_unless((clone $query)->where('id', $template)->exists(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('mail_templates')->where('insurance_company_id', $company)->ignore($template)],
            'recipient' => 'nullable|string|max:2000',
            'subject' => ['required', 'string', 'max:1000', 'not_regex:/[\r\n]/'],
            'body' => 'required|string|max:100000',
            'document_type_id' => 'nullable|integer|exists:document_types,id',
        ]);
        if ($template === null) {
            $template = DB::table('mail_templates')->insertGetId($data + ['insurance_company_id' => $company, 'created_at' => now(), 'updated_at' => now()]);
        } else {
            $query->where('id', $template)->update($data + ['updated_at' => now()]);
        }
        return ['data' => DB::table('mail_templates')->find($template)];
    }

    public function destroy(int $company, int $template)
    {
        abort_unless(DB::table('mail_templates')->where('insurance_company_id', $company)->where('id', $template)->delete(), 404);
        return response()->noContent();
    }

    public function forApplication(int $application)
    {
        $case = Application::findOrFail($application);
        Gate::authorize('viewCorrespondence', $case);
        $variables = ['{case_id}' => (string) $case->id, '{claim}' => (string) $case->numberInsuranceCompanyApplication, '{vin}' => (string) $case->vin];
        return ['data' => DB::table('mail_templates')->where('insurance_company_id', $case->id_insuranceCompany)->orderBy('name')->get()->map(function ($row) use ($variables) {
            $row->subject = preg_replace('/[\r\n]+/', ' ', strtr($row->subject, $variables));
            $row->body = strtr($row->body, $variables);
            return $row;
        })];
    }
}