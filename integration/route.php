<?php
// СКОПИРУЙТЕ маршрут внутрь существующей auth:sanctum-группы routes/api.php.
// Не подключайте этот файл отдельной незащищённой группой.
Route::get(
    'applications/{applicationId}/documents/{documentId}/generated-spreadsheet',
    \App\Http\Controllers\Api\GeneratedSpreadsheetDownloadController::class
)->whereNumber('applicationId')->whereNumber('documentId');
