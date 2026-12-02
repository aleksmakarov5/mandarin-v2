<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Services\PrintForms\PrintFormManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PrintFormController extends Controller
{
    public function __construct(
        protected PrintFormManager $printManager
    ) {
    }

    /**
     * Список печатных форм, разрешенных для данного дела
     */
    public function getAvailableForms(int $id): JsonResponse
    {
        $app = Application::with('ourCompany.legalEntity')->findOrFail($id);
        $forms = $this->printManager->getAvailableFormsForApplication($app);

        return response()->json([
            'forms' => $forms,
            'default_legal_entity' => $app->ourCompany?->legalEntity ? [
                'id' => $app->ourCompany->legalEntity->id,
                'name' => $app->ourCompany->legalEntity->name,
                'has_facsimile' => !empty($app->ourCompany->legalEntity->facsimile_path)
            ] : null,
        ]);
    }

    /**
     * Генерация документа
     */
    public function generate(int $id, Request $request): BinaryFileResponse
    {
        $request->validate([
            'form_code' => 'required|string',
            'use_facsimile' => 'nullable|boolean',
            'legal_entity_id' => 'nullable|integer|exists:legal_entities,id',
        ]);

        $app = Application::findOrFail($id);

        $filePath = $this->printManager->buildDocument(
            app: $app,
            formCode: $request->input('form_code'),
            useFacsimile: (bool) $request->input('use_facsimile', false),
            legalEntityId: $request->input('legal_entity_id')
        );

        $downloadName = sprintf(
            '%s_дело_%s_%s.docx',
            mb_strtoupper($request->input('form_code')),
            $app->claim_number ?? $app->id,
            now()->format('d-m-Y')
        );

        return response()->download($filePath, $downloadName)->deleteFileAfterSend(true);
    }
}