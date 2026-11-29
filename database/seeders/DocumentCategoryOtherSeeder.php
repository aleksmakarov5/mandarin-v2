<?php

namespace Database\Seeders;

use App\Models\DocumentType;
use Illuminate\Database\Seeder;

class DocumentCategoryOtherSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['incoming_other', 'Прочие входящие документы', 'incoming'],
            ['client_other', 'Прочие документы клиента', 'client'],
            [
                'vehicle_movement_other',
                'Прочие документы по автомобилю',
                'vehicle_movement',
            ],
            ['photo_archive_other', 'Прочие фотокомплекты', 'photo_archive'],
            ['closing_other', 'Прочие закрывающие документы', 'closing'],
            [
                'supporting_other',
                'Прочие подтверждающие документы',
                'supporting',
            ],
        ];

        foreach ($types as [$code, $name, $category]) {
            DocumentType::firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'category' => $category,
                    'document_kind' => 'mixed',

                    /*
                     * Это классификация, а не указание способа просмотра.
                     * PDF не превращается в галерею из-за назначения типа.
                     */
                    'is_photo' => false,
                    'is_archive' => false,
                    'is_generated' => false,

                    'allows_upload' => true,
                    'allows_multiple' => true,
                    'allows_generation' => false,

                    'default_sto_view' => false,
                    'workflow_code' => null,
                    'is_active' => true,
                    'sort_order' => 999,
                ]
            );
        }
    }
}