<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PrintFormTypesSeeder extends Seeder
{
    public function run(): void
    {
        /*
         * parts / works обозначают потребность в табличных
         * данных. Конкретные маркеры определяет обработчик
         * формы, а не эти флаги.
         *
         * Не обновляем существующие записи:
         * сохраняем настройки администратора.
         */
        $definitions = [
            [
                'code' => 'dk',
                'name' => 'Договор восстановительного ремонта',
                'category' => 'client',
                'facsimile' => false,
                'parts' => false,
                'works' => false,
                'order' => 10,
            ],
            [
                'code' => 'ds',
                'name' => 'Дополнительное соглашение',
                'category' => 'client',
                'facsimile' => false,
                'parts' => true,
                'works' => true,
                'order' => 20,
            ],
            [
                'code' => 'if',
                'name' => 'Информационный акт',
                'category' => 'client',
                'facsimile' => false,
                'parts' => false,
                'works' => false,
                'order' => 30,
            ],
            [
                'code' => 'sogl',
                'name' => 'Соглашение о ремонте',
                'category' => 'client',
                'facsimile' => false,
                'parts' => false,
                'works' => false,
                'order' => 40,
            ],
            [
                'code' => 'zayav',
                'name' => 'Заявление о страховом возмещении',
                'category' => 'client',
                'facsimile' => false,
                'parts' => false,
                'works' => false,
                'order' => 50,
            ],
            [
                'code' => 'ap',
                'name' => 'Акт приёма автомобиля в ремонт',
                'category' => 'movement',
                'facsimile' => false,
                'parts' => false,
                'works' => false,
                'order' => 60,
            ],
            [
                'code' => 'as',
                'name' => 'Акт сдачи автомобиля',
                'category' => 'movement',
                'facsimile' => false,
                'parts' => false,
                'works' => false,
                'order' => 70,
            ],
            [
                'code' => 'hda',
                'name' => 'Акт скрытых повреждений',
                'category' => 'movement',
                'facsimile' => false,
                'parts' => false,
                'works' => true,
                'order' => 80,
            ],
            [
                'code' => 'rv',
                'name' => 'Ремонтная ведомость',
                'category' => 'movement',
                'facsimile' => false,
                'parts' => true,
                'works' => true,
                'order' => 90,
            ],
            [
                'code' => 'pzn',
                'name' => 'Предварительный заказ-наряд',
                'category' => 'closing',
                'facsimile' => true,
                'parts' => true,
                'works' => true,
                'order' => 100,
            ],
            [
                'code' => 'avr',
                'name' => 'Акт выполненных работ',
                'category' => 'closing',
                'facsimile' => true,
                'parts' => false,
                'works' => false,
                'order' => 110,
            ],
            [
                'code' => 'upd',
                'name' => 'УПД ремонта',
                'category' => 'closing',
                'facsimile' => true,
                'parts' => false,
                'works' => false,
                'order' => 120,
            ],
            [
                'code' => 'upd_def',
                'name' => 'УПД дефектовки',
                'category' => 'closing',
                'facsimile' => true,
                'parts' => false,
                'works' => false,
                'order' => 130,
            ],
        ];

        DB::transaction(function () use ($definitions): void {
            foreach ($definitions as $definition) {
                DB::table('print_form_types')->updateOrInsert(
                    ['code' => $definition['code']],
                    $this->valuesForNewForm($definition)
                );
            }
        });
    }

    private function valuesForNewForm(array $definition): array
    {
        /*
         * Для уже заведённых форм updateOrInsert получает
         * пустой набор изменений и не меняет настройки.
         */
        $exists = DB::table('print_form_types')
            ->where('code', $definition['code'])
            ->exists();

        if ($exists) {
            return [];
        }

        return [
            'name' => $definition['name'],
            'category' => $definition['category'],

            'supports_facsimile' => $definition['facsimile'],
            'has_parts_table' => $definition['parts'],
            'has_works_table' => $definition['works'],

            'is_active' => true,
            'sort_order' => $definition['order'],

            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}