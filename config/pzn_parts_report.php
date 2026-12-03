<?php

return [
    'template_disk' => 'print_templates',
    'template_path' => 'xlsx/ingosstrakh/parts-v1.xlsx',

    // Имена полей исходных строк spare_parts. Не подменяем цены запасными.
    'fields' => [
        'rsa' => 'price_ic',
        'pzn' => 'price_pzn',
        'original' => 'price_original',
        'analogue' => 'price_analogue',
        'used' => 'price_used',
        'catalog' => 'part_number',
        'name' => 'name',
    ],

    // selected_mrk содержит текст выбора, selected_price — числовой вариант.
    // По умолчанию вариант распознаётся по тексту selected_mrk.
    // Для приоритета числового поля заполните словарь по реальному справочнику:
    // '2' => 'analogue', '3' => 'used', ...
    // Не включаем неподтверждённую кодировку автоматически.
    'selection_codes' => [],
];
