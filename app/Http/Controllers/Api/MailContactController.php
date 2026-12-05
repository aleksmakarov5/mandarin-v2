<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MailAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MailContactController extends Controller
{
    public function forApplication(Request $request, int $application)
    {
        $case = \App\Models\Application::findOrFail($application);
        Gate::forUser($request->user())->authorize('viewCorrespondence', $case);
        $account = MailAccount::visibleTo($request->user())->where('our_company_id', $case->our_company)->where('is_active', true)->firstOrFail();
        return ['data' => DB::table('mail_contacts')->where('our_company_id', $account->our_company_id)
            ->where(fn ($q) => $q->whereNull('insurance_company_id')->orWhere('insurance_company_id', $case->id_insuranceCompany))
            ->where(fn ($q) => $q->whereNull('city_id')->orWhere('city_id', $case->id_city))->orderBy('name')->get()];
    }

    public function index(Request $request, int $account)
    {
        $model = $this->account($request, $account);
        return ['data' => DB::table('mail_contacts')->where('our_company_id', $model->our_company_id)->orderBy('name')->get()];
    }

    public function store(Request $request, int $account)
    {
        $model = $this->account($request, $account);
        $data = $request->validate(['name'=>'required|string|max:255','email'=>['required','email:rfc','max:255',Rule::unique('mail_contacts')->where('our_company_id',$model->our_company_id)],'organization'=>'nullable|string|max:255','phone'=>'nullable|string|max:64','insurance_company_id'=>'nullable|integer|exists:insurance_companies,id','city_id'=>'nullable|integer|exists:cities,id']);
        $id = DB::table('mail_contacts')->insertGetId($data + ['our_company_id'=>$model->our_company_id,'mail_account_id'=>null,'created_at'=>now(),'updated_at'=>now()]);
        return response()->json(['data'=>DB::table('mail_contacts')->find($id)],201);
    }

    public function update(Request $request, int $account, int $contact)
    {
        $model = $this->account($request, $account);
        $query = DB::table('mail_contacts')->where('our_company_id',$model->our_company_id)->where('id',$contact);
        abort_unless($query->exists(),404);
        $data = $request->validate(['name'=>'required|string|max:255','email'=>['required','email:rfc','max:255',Rule::unique('mail_contacts')->where('our_company_id',$model->our_company_id)->ignore($contact)],'organization'=>'nullable|string|max:255','phone'=>'nullable|string|max:64','insurance_company_id'=>'nullable|integer|exists:insurance_companies,id','city_id'=>'nullable|integer|exists:cities,id']);
        $query->update($data+['updated_at'=>now()]); return ['data'=>$query->first()];
    }

    public function destroy(Request $request, int $account, int $contact)
    {
        $model=$this->account($request,$account); abort_unless(DB::table('mail_contacts')->where('our_company_id',$model->our_company_id)->where('id',$contact)->delete(),404); return response()->noContent();
    }

    private function account(Request $request, int $id): MailAccount { return MailAccount::visibleTo($request->user())->findOrFail($id); }
}