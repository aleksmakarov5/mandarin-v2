<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\InsuranceCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InsuranceCompanyPrintFormController extends Controller
{
    public function index(
        Request $request,
        int $companyId
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $company = InsuranceCompany::findOrFail($companyId);

        $forms = DB::table('print_form_types')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get([
                'id',
                'code',
                'name',
                'category',
                'is_active',
                'supports_facsimile',
            ]);

        $selectedIds = DB::table('insurance_company_print_forms')
            ->where('insurance_company_id', $company->id)
            ->pluck('print_form_type_id')
            ->map(fn($id): int => (int) $id)
            ->all();

        $formsWithTemplates = DB::table('print_form_templates')
            ->whereNull('insurance_company_id')
            ->where('is_active', true)
            ->pluck('print_form_type_id')
            ->map(fn($id): int => (int) $id)
            ->all();

        return response()->json([
            'data' => [
                'company_id' => (int) $company->id,

                'forms' => $forms->map(
                    fn($form): array => [
                        'id' => (int) $form->id,
                        'code' => $form->code,
                        'name' => $form->name,
                        'category' => $form->category,
                        'is_active' => (bool) $form->is_active,

                        'supports_facsimile' =>
                            (bool) $form->supports_facsimile,

                        'has_template' => in_array(
                            (int) $form->id,
                            $formsWithTemplates,
                            true
                        ),
                    ]
                )->values(),

                'selected_ids' => $selectedIds,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(
        Request $request,
        int $companyId
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            /*
             * Пустой массив допустим:
             * он запрещает все формы для этой СК.
             */
            'form_ids' => ['present', 'array', 'max:1000'],

            'form_ids.*' => [
                'required',
                'integer',
                'distinct',
                'exists:print_form_types,id',
            ],
        ]);

        $ids = array_values(array_unique(
            array_map('intval', $data['form_ids'])
        ));

        DB::transaction(function () use ($companyId, $ids): void {
            /*
             * Блокируем СК, чтобы две записи списка
             * не смешались друг с другом.
             */
            $company = InsuranceCompany::query()
                ->lockForUpdate()
                ->findOrFail($companyId);

            DB::table('insurance_company_print_forms')
                ->where('insurance_company_id', $company->id)
                ->delete();

            if ($ids === []) {
                return;
            }

            $now = now();

            $rows = array_map(
                fn(int $formId): array => [
                    'insurance_company_id' => $company->id,
                    'print_form_type_id' => $formId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                $ids
            );

            DB::table('insurance_company_print_forms')
                ->insert($rows);
        });

        return response()->json([
            'data' => [
                'company_id' => $companyId,
                'selected_ids' => $ids,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless(
            $request->user()?->isSystemAdmin(),
            403
        );
    }
}