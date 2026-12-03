<?php

namespace Database\Seeders;

use App\Models\DocumentType;
use Illuminate\Database\Seeder;

class PznPartsReportDocumentTypeSeeder extends Seeder
{
    public function run(): void
    {
        DocumentType::updateOrCreate(
            ['code' => 'generated_pzn_parts_report'],
            [
                'name' => 'Таблица запчастей — приложение к ПЗН',
                'category' => 'closing',
                'document_kind' => 'print_form',
                'workflow_code' => null,
                'is_photo' => false,
                'is_archive' => false,
                'is_generated' => true,
                'allows_multiple' => false,
                'allows_upload' => false,
                'allows_generation' => false,
                'default_sto_view' => false,
                'is_active' => true,
                'sort_order' => 934,
            ]
        );
    }
}
