<?php

namespace Database\Seeders;

use App\Models\DocumentType;
use Illuminate\Database\Seeder;

class GeneratedPrintFormTypesSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            [
                'code' => 'generated_sch',
                'name' => 'Счёт на оплату',
                'category' => 'closing',
                'sort_order' => 900,
            ],
            [
                'code' => 'generated_zn',
                'name' => 'Заказ-наряд',
                'category' => 'closing',
                'sort_order' => 901,
            ],
            [
                'code' => 'generated_sch_def',
                'name' => 'Счёт за дефектовку',
                'category' => 'closing',
                'sort_order' => 902,
            ],
            [
                'code' => 'generated_dk',
                'name' => 'Договор восстановительного ремонта',
                'category' => 'client',
                'sort_order' => 910,
            ],
            [
                'code' => 'generated_ds',
                'name' => 'Дополнительное соглашение',
                'category' => 'client',
                'sort_order' => 911,
            ],
            [
                'code' => 'generated_if',
                'name' => 'Информационный акт',
                'category' => 'client',
                'sort_order' => 912,
            ],
            [
                'code' => 'generated_sogl',
                'name' => 'Соглашение о ремонте',
                'category' => 'client',
                'sort_order' => 913,
            ],
            [
                'code' => 'generated_ap',
                'name' => 'Акт приёма автомобиля в ремонт',
                'category' => 'vehicle_movement',
                'sort_order' => 920,
            ],
            [
                'code' => 'generated_ap_osmotr',
                'name' => 'Акт приёма автомобиля на осмотр',
                'category' => 'vehicle_movement',
                'sort_order' => 921,
            ],
            [
                'code' => 'generated_as',
                'name' => 'Акт сдачи автомобиля',
                'category' => 'vehicle_movement',
                'sort_order' => 922,
            ],
            [
                'code' => 'generated_hda',
                'name' => 'Акт скрытых повреждений',
                'category' => 'vehicle_movement',
                'sort_order' => 923,
            ],
            [
                'code' => 'generated_rv',
                'name' => 'Ремонтная ведомость',
                'category' => 'vehicle_movement',
                'sort_order' => 924,
            ],
            [
                'code' => 'generated_avr',
                'name' => 'Акт выполненных работ',
                'category' => 'closing',
                'sort_order' => 930,
            ],
            [
                'code' => 'generated_pzn',
                'name' => 'Предварительный заказ-наряд',
                'category' => 'closing',
                'sort_order' => 931,
            ],
            [
                'code' => 'generated_upd',
                'name' => 'УПД ремонта',
                'category' => 'closing',
                'sort_order' => 932,
            ],
            [
                'code' => 'generated_upd_def',
                'name' => 'УПД дефектовки',
                'category' => 'closing',
                'sort_order' => 933,
            ],
        ];

        foreach ($types as $type) {
            DocumentType::updateOrCreate(
                ['code' => $type['code']],
                [
                    'name' => $type['name'],
                    'category' => $type['category'],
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
                    'sort_order' => $type['sort_order'],
                ]
            );
        }
    }
}