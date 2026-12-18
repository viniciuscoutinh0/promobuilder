<?php

declare(strict_types=1);

use App\Enums\HostKind;
use App\Http\Controllers\Auth\HostAuthController;
use App\Http\Controllers\Auth\HostLogoutController;
use App\Http\Controllers\Preview\PreviewController;
use App\Http\Middleware\AuthenticateAppRequest;
use Illuminate\Support\Facades\Route;

// Preview host: no "web" middleware, so no platform session, CSRF or encrypted cookies here.
Route::domain('{'.HostKind::Preview->routeParameter().'}.'.config('promobuilder.preview_domain'))
    ->where([HostKind::Preview->routeParameter() => HostKind::Preview->subdomainPattern()])
    ->group(function (): void {
        Route::get('/__pb/auth', HostAuthController::class)->defaults('host', HostKind::Preview->value)->name('preview.auth');
        Route::post('/__pb/logout', HostLogoutController::class)->defaults('host', HostKind::Preview->value)->name('preview.logout');
        Route::get('/__pb/check', [PreviewController::class, 'check'])->name('preview.check');

        Route::prefix('_api')
            ->middleware(['throttle:app-api', AuthenticateAppRequest::class.':'.HostKind::Preview->value])
            ->name('preview.api.')
            ->group(base_path('routes/gateway.php'));
    });
