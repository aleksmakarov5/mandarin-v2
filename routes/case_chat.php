<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CaseChatController;
// Подключается один раз из routes/api.php. Итоговый префикс /api/case-chat.
// Использует тот же Sanctum guard, что и остальной API.
Route::middleware(['auth:sanctum', 'throttle:180,1'])->prefix('case-chat')->group(function () {
    Route::get('summary', [CaseChatController::class, 'summary']);
    Route::get('notifications', [CaseChatController::class, 'notifications']);
    Route::get('attachments/{attachment}', [CaseChatController::class, 'attachment'])->whereNumber('attachment');
    Route::get('applications/{application}/context', [CaseChatController::class, 'context'])->whereNumber('application');
    Route::get('applications/{application}/messages', [CaseChatController::class, 'index'])->whereNumber('application');
    Route::get('applications/{application}/messages/{message}', [CaseChatController::class, 'show'])->whereNumber('application')->whereNumber('message');
    Route::post('applications/{application}/messages', [CaseChatController::class, 'store'])->whereNumber('application')->middleware('throttle:30,1');
    Route::post('applications/{application}/read', [CaseChatController::class, 'read'])->whereNumber('application');
    Route::post('applications/{application}/messages/{message}/unread', [CaseChatController::class, 'unread'])->whereNumber('application')->whereNumber('message');
    Route::get(
        'image-attachments/{attachment}',
        [
            \App\Http\Controllers\CaseChatImageController::class,
            'show',
        ]
    )->whereNumber('attachment');
});
