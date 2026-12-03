<?php

use App\Modules\Defectation\Controller;
use Illuminate\Support\Facades\Route;

/*
 * Файл подключается из routes/api.php.
 * Префикс /api и middleware api применяются снаружи.
 */
Route::middleware([
    'auth:sanctum',
    'throttle:120,1',
])
    ->prefix('applications/{applicationId}/defectation')
    ->whereNumber('applicationId')
    ->group(function (): void {
        Route::get('sheets', [
            Controller::class,
            'index',
        ]);

        Route::post('sheets', [
            Controller::class,
            'store',
        ]);

        Route::get('galleries', [
            Controller::class,
            'galleries',
        ]);

        Route::get('sheets/{sheetId}', [
            Controller::class,
            'show',
        ])->whereNumber('sheetId');

        Route::put('sheets/{sheetId}', [
            Controller::class,
            'update',
        ])->whereNumber('sheetId');

        Route::get('photos/{fileId}', [
            Controller::class,
            'photo',
        ])->whereNumber('fileId');

        Route::post('acts', [
            Controller::class,
            'generate',
        ]);

        Route::get('acts/{runId}', [
            Controller::class,
            'run',
        ])->whereNumber('runId');

        Route::get(
            'permissions',
            [
                \App\Modules\Defectation\Controller::class,
                'permissions',
            ]
        );

    });