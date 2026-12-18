<?php

declare(strict_types=1);

use App\Enums\GrantableKind;
use App\Http\Controllers\Apps\AppEmailController;
use App\Http\Controllers\Apps\AppRoleController;
use App\Http\Controllers\Apps\HouseDataController;
use App\Http\Controllers\Apps\MeController;
use App\Http\Controllers\Apps\TableController;
use App\Http\Middleware\RefuseExportToken;
use App\Http\Middleware\RequireAppUser;
use App\Http\Middleware\UseSourceAppContext;
use App\Services\AppData\AppSchemaRules;
use Illuminate\Support\Facades\Route;

// Gateway of the generated apps (SDK in src/lib/promobuilder.ts of the template), loaded under
// /_api of the preview host and of the published app host. The routes the exporter reads a
// published deck's data through (ADR 0016) drop RefuseExportToken; every other one refuses it.

Route::get('/me', MeController::class)->withoutMiddleware(RefuseExportToken::class)->name('me');

// The app's roles and who holds them (ADR 0013).
Route::prefix('roles')->name('roles.')->middleware(RequireAppUser::class.':roles')->group(function (): void {
    Route::get('/', [AppRoleController::class, 'index'])->name('index');
    Route::get('/groups', [AppRoleController::class, 'groups'])->name('groups');
    Route::post('/assign', [AppRoleController::class, 'assign'])->name('assign');
    Route::post('/revoke', [AppRoleController::class, 'revoke'])->name('revoke');
});

Route::get('/datasets/{dataset}', [HouseDataController::class, 'dataset'])
    ->where('dataset', GrantableKind::NAME)
    ->withoutMiddleware(RefuseExportToken::class)
    ->name('datasets.list');
Route::post('/queries/{query}', [HouseDataController::class, 'query'])
    ->where('query', GrantableKind::NAME)
    ->withoutMiddleware(RefuseExportToken::class)
    ->name('queries.run');

// The app's emails, from the templates its version froze (ADR 0012).
Route::middleware(RequireAppUser::class.':emails')->group(function (): void {
    Route::post('/emails', [AppEmailController::class, 'send'])->name('emails.send');
    Route::get('/emails/{email}', [AppEmailController::class, 'status'])->where('email', '[0-9A-Za-z]{26}')->name('emails.status');
});

// The app's own SQLite database (db/migrations, db/queries, app.config.json "tables").
Route::prefix('db')->name('db.')->group(function (): void {
    Route::post('/queries/{query}', [TableController::class, 'query'])
        ->where('query', AppSchemaRules::NAME)
        ->withoutMiddleware(RefuseExportToken::class)
        ->name('queries.run');

    Route::prefix('tables/{table}')
        ->where(['table' => AppSchemaRules::NAME, 'id' => '[1-9][0-9]{0,17}'])
        ->name('tables.')
        ->group(function (): void {
            Route::get('/', [TableController::class, 'index'])->withoutMiddleware(RefuseExportToken::class)->name('index');
            Route::post('/', [TableController::class, 'store'])->name('store');
            Route::get('/{id}', [TableController::class, 'show'])->withoutMiddleware(RefuseExportToken::class)->name('show');
            Route::patch('/{id}', [TableController::class, 'update'])->name('update');
            Route::delete('/{id}', [TableController::class, 'destroy'])->name('destroy');
        });
});

// A deck reads the app it was made from, read-only, with the reader's own access (ADR 0025).
Route::prefix('source-app')
    ->name('source-app.')
    ->middleware([RequireAppUser::class.':source-app', UseSourceAppContext::class])
    ->withoutMiddleware(RefuseExportToken::class)
    ->group(function (): void {
        Route::post('/queries/{query}', [TableController::class, 'query'])->where('query', AppSchemaRules::NAME)->name('queries.run');
        Route::get('/tables/{table}', [TableController::class, 'index'])->where('table', AppSchemaRules::NAME)->name('tables.index');
        Route::get('/tables/{table}/{id}', [TableController::class, 'show'])
            ->where(['table' => AppSchemaRules::NAME, 'id' => '[1-9][0-9]{0,17}'])
            ->name('tables.show');
    });
