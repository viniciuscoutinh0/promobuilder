<?php

declare(strict_types=1);

use App\Http\Controllers\Apps\HouseDataController;
use App\Http\Controllers\Apps\MeController;
use App\Http\Controllers\Apps\RecordController;
use App\Http\Controllers\Preview\PreviewController;
use App\Http\Middleware\AuthenticateAppRequest;
use Illuminate\Support\Facades\Route;

// Preview host: no "web" middleware, so no platform session, CSRF or encrypted cookies here.
Route::domain('{publicId}.'.config('promobuilder.preview_domain'))
    ->where(['publicId' => '[0-9a-z]{26}'])
    ->group(function (): void {
        Route::get('/__pb/auth', [PreviewController::class, 'auth'])->name('preview.auth');
        Route::get('/__pb/check', [PreviewController::class, 'check'])->name('preview.check');

        // Gateway of the generated app (SDK in src/lib/promobuilder.ts of the template).
        Route::prefix('_api')
            ->middleware(['throttle:app-api', AuthenticateAppRequest::class])
            ->name('preview.api.')
            ->group(function (): void {
                Route::get('/me', MeController::class)->name('me');

                Route::get('/datasets/{dataset}', [HouseDataController::class, 'dataset'])
                    ->where('dataset', '[a-z][a-z0-9_]{0,63}')
                    ->name('datasets.list');
                Route::post('/queries/{query}', [HouseDataController::class, 'query'])
                    ->where('query', '[a-z][a-z0-9_]{0,63}')
                    ->name('queries.run');

                Route::prefix('db/{collection}')
                    ->where(['collection' => '[a-z][a-z0-9_]{0,63}', 'id' => '[0-9a-z]{26}'])
                    ->name('records.')
                    ->group(function (): void {
                        Route::get('/', [RecordController::class, 'index'])->name('index');
                        Route::post('/', [RecordController::class, 'store'])->name('store');
                        Route::get('/{id}', [RecordController::class, 'show'])->name('show');
                        Route::patch('/{id}', [RecordController::class, 'update'])->name('update');
                        Route::delete('/{id}', [RecordController::class, 'destroy'])->name('destroy');
                    });
            });
    });
