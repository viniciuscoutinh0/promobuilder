<?php

declare(strict_types=1);

use App\Enums\HostKind;
use App\Http\Controllers\Auth\HostAuthController;
use App\Http\Controllers\Publishing\PublishedAppController;
use App\Http\Middleware\AuthenticateAppRequest;
use Illuminate\Support\Facades\Route;

// Published apps: {slug}.{apps_domain}. Like the preview host: no "web" middleware, no platform session.
Route::domain('{'.HostKind::App->routeParameter().'}.'.config('promobuilder.apps_domain'))
    ->where([HostKind::App->routeParameter() => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
    ->group(function (): void {
        Route::get('/__pb/auth', HostAuthController::class)->defaults('host', HostKind::App->value)->name('apps.auth');
        Route::get('/__pb/check', [PublishedAppController::class, 'check'])->name('apps.check');
        Route::get('/__pb/login', [PublishedAppController::class, 'login'])->name('apps.login');

        Route::prefix('_api')
            ->middleware(['throttle:app-api', AuthenticateAppRequest::class.':'.HostKind::App->value])
            ->name('apps.api.')
            ->group(base_path('routes/gateway.php'));
    });
