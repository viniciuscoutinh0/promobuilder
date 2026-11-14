<?php

declare(strict_types=1);

use App\Http\Controllers\Preview\PreviewController;
use App\Http\Middleware\AuthenticateAppRequest;
use Illuminate\Support\Facades\Route;

// Preview host: no "web" middleware, so no platform session, CSRF or encrypted cookies here.
Route::domain('{publicId}.'.config('promobuilder.preview_domain'))
    ->where(['publicId' => '[0-9a-z]{26}'])
    ->group(function (): void {
        Route::get('/__pb/auth', [PreviewController::class, 'auth'])->name('preview.auth');
        Route::get('/__pb/check', [PreviewController::class, 'check'])->name('preview.check');

        Route::prefix('_api')
            ->middleware(['throttle:app-api', AuthenticateAppRequest::class.':preview'])
            ->name('preview.api.')
            ->group(base_path('routes/gateway.php'));
    });
