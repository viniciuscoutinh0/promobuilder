<?php

declare(strict_types=1);

use App\Enums\HostKind;
use App\Http\Controllers\Apps\AnalyticsController;
use App\Http\Controllers\Apps\AppInstallController;
use App\Http\Controllers\Apps\DeckExportController;
use App\Http\Controllers\Auth\HostAuthController;
use App\Http\Controllers\Auth\HostLogoutController;
use App\Http\Controllers\Publishing\PublishedAppController;
use App\Http\Middleware\AuthenticateAppRequest;
use App\Http\Middleware\RefuseExportToken;
use App\Http\Middleware\RequireAppUser;
use Illuminate\Support\Facades\Route;

// Published apps: {slug}.{apps_domain}. Like the preview host: no "web" middleware, no platform session.
Route::domain('{'.HostKind::App->routeParameter().'}.'.config('promobuilder.apps_domain'))
    ->where([HostKind::App->routeParameter() => HostKind::App->subdomainPattern()])
    ->group(function (): void {
        Route::get('/__pb/auth', HostAuthController::class)->defaults('host', HostKind::App->value)->name('apps.auth');
        Route::post('/__pb/logout', HostLogoutController::class)->defaults('host', HostKind::App->value)->name('apps.logout');
        Route::get('/__pb/check', [PublishedAppController::class, 'check'])->name('apps.check');
        Route::get('/__pb/login', [PublishedAppController::class, 'login'])->name('apps.login');

        // "Instalar" in Chrome (ADR 0023): nginx sends /__pb/ here with no session check.
        Route::get('/__pb/manifest.webmanifest', [AppInstallController::class, 'manifest'])->name('apps.manifest');
        Route::get('/__pb/sw.js', [AppInstallController::class, 'serviceWorker'])->name('apps.service-worker');
        Route::get('/__pb/icon-{size}.png', [AppInstallController::class, 'icon'])->whereIn('size', ['192', '512'])->name('apps.icon');

        Route::prefix('_api')
            ->middleware(['throttle:app-api', RefuseExportToken::class, AuthenticateAppRequest::class.':'.HostKind::App->value])
            ->name('apps.api.')
            ->group(function (): void {
                require base_path('routes/gateway.php');

                // Page views for the project's Análises: the published app only, never the preview.
                Route::post('/analytics/view', [AnalyticsController::class, 'view'])->name('analytics.view');

                // Downloads of a published deck (ADR 0016): only on the published host, never the preview.
                Route::prefix('exports')->name('exports.')->middleware(RequireAppUser::class.':deck downloads')->group(function (): void {
                    Route::get('/', [DeckExportController::class, 'index'])->name('index');
                    Route::post('/', [DeckExportController::class, 'store'])->name('store');
                    Route::get('/{export}', [DeckExportController::class, 'show'])->where('export', '[0-9A-Za-z]{26}')->name('show');
                    Route::get('/{export}/file', [DeckExportController::class, 'file'])->where('export', '[0-9A-Za-z]{26}')->name('file');
                });
            });
    });
