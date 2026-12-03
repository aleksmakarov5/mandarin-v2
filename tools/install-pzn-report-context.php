<?php

// Запуск из корня проекта: php tools/install-pzn-report-context.php
$path = dirname(__DIR__) . '/app/Services/PrintForms/PrintFormContextService.php';
$current = file_get_contents($path);
if ($current === false) {
    throw new RuntimeException('Не удалось прочитать PrintFormContextService.php.');
}
if (str_contains($current, 'private PznPartsReportContextBuilder $pznPartsReport')) {
    throw new RuntimeException('Интеграция уже присутствует. Повторно изменения не применены.');
}
$edits = [
    [
        'private PrintFormCapabilityService $capabilities' . "\n    ) {",
        'private PrintFormCapabilityService $capabilities,' . "\n"
            . '        private PznPartsReportContextBuilder $pznPartsReport' . "\n    ) {",
    ],
    [
        <<<'FIND'
        return [
            'forms' => [
                $formCode => $prepared['context'],
            ],
            'legal_entity_id' => (int) $prepared['legal_entity_id'],
        ];
FIND,
        <<<'REPLACE'
        return [
            'forms' => array_merge(
                [$formCode => $prepared['context']],
                $prepared['attachments'] ?? []
            ),
            'legal_entity_id' => (int) $prepared['legal_entity_id'],
        ];
REPLACE,
    ],
    [
        <<<'FIND'
            $context = $this->financialContextBuilder->build(
                $source,
                $code,
                $documentDate
            );

            $context['template'] = $this->template($code);

            return [
                'context' => $context,
                'legal_entity_id' =>
                    (int) $source['legal_entity_id'],
            ];
FIND,
        <<<'REPLACE'
            $context = $this->financialContextBuilder->build(
                $source,
                $code,
                $documentDate
            );

            $context['template'] = $this->template($code);

            return [
                'context' => $context,
                'legal_entity_id' =>
                    (int) $source['legal_entity_id'],
                'attachments' => $code === 'pzn'
                    ? $this->pznPartsReport->attachments($source, $context, $documentDate)
                    : [],
            ];
REPLACE,
    ],
];
// Нормализуем только переводы строк; сначала проверяем ВСЕ якоря.
$normalized = str_replace("\r\n", "\n", $current);
foreach ($edits as [$find, $replace]) {
    if (substr_count($normalized, $find) !== 1) {
        throw new RuntimeException('Исходный сервис отличается от присланного. Файл не изменён. Якорь: ' . substr($find, 0, 180));
    }
}
$updated = $normalized;
foreach ($edits as [$find, $replace]) {
    $updated = str_replace($find, $replace, $updated);
}
$backup = $path . '.before-pzn-report-' . date('YmdHis') . '.bak';
if (file_put_contents($backup, $current, LOCK_EX) === false
    || file_put_contents($path, $updated, LOCK_EX) === false) {
    throw new RuntimeException('Ошибка записи. Проверьте исходник и резервную копию.');
}
echo "Контекст ПЗН подключён. Резервная копия: {$backup}\n";
