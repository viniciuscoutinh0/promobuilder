<?php

declare(strict_types=1);

use App\Http\Controllers\Apps\HouseDataController;
use App\Http\Controllers\Apps\MeController;
use App\Http\Controllers\Apps\RecordController;
use Illuminate\Support\Facades\Route;

// Gateway of the generated apps (SDK in src/lib/promobuilder.ts of the template), loaded under
// /_api of the preview host and of the published app host.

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
