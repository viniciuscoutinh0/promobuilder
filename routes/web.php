<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\DevLoginController;
use App\Http\Controllers\Auth\EntraController;
use App\Http\Controllers\Projects\AppDataDownloadController;
use App\Http\Controllers\Projects\HomeController;
use App\Http\Controllers\Projects\ProjectFileDownloadController;
use App\Http\Controllers\Publishing\OpenAppController;
use App\Livewire\Admin\Connections as AdminConnections;
use App\Livewire\Admin\DataGrants as AdminDataGrants;
use App\Livewire\Admin\Datasets as AdminDatasets;
use App\Livewire\Admin\Feedback as AdminFeedback;
use App\Livewire\Admin\Groups as AdminGroups;
use App\Livewire\Admin\NamedQueries as AdminNamedQueries;
use App\Livewire\Admin\Skills as AdminSkills;
use App\Livewire\Admin\Users\Index as AdminUsersIndex;
use App\Livewire\Projects\Create as ProjectsCreate;
use App\Livewire\Projects\Index as ProjectsIndex;
use App\Livewire\Projects\Show as ProjectsShow;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::view('/entrar', 'auth.login')->name('login');
    Route::get('/auth/microsoft/redirect', [EntraController::class, 'redirect'])->name('auth.microsoft.redirect');
    Route::get('/auth/microsoft/callback', [EntraController::class, 'callback'])->name('auth.microsoft.callback');
});

if (config('promobuilder.dev_login') && app()->environment('local')) {
    Route::get('/dev/login/{user}', DevLoginController::class)->name('dev.login');
}

Route::middleware('auth')->group(function (): void {
    Route::get('/', HomeController::class)->name('home');
    Route::livewire('/novo', ProjectsCreate::class)->name('projects.create');
    Route::livewire('/projetos', ProjectsIndex::class)->name('projects.index');
    Route::livewire('/projetos/{project:slug}', ProjectsShow::class)->name('projects.show');
    Route::prefix('/projetos/{project:slug}/banco/{environment}')
        ->where(['environment' => 'preview|production', 'table' => '[a-z][a-z0-9_]{0,62}'])
        ->name('projects.data.')
        ->group(function (): void {
            // Each download writes a full copy of the database first.
            Route::get('/download', [AppDataDownloadController::class, 'database'])->middleware('throttle:6,1')->name('download');
            Route::get('/{table}/csv', [AppDataDownloadController::class, 'csv'])->middleware(['signed', 'throttle:30,1'])->name('csv');
        });
    // The file must belong to the project in the address (scoped binding).
    Route::get('/projetos/{project:slug}/arquivos/{file}', ProjectFileDownloadController::class)
        ->scopeBindings()->name('projects.files.download');
    Route::post('/sair', [EntraController::class, 'logout'])->name('logout');
    // Sign-in hop to a published app: hands a one-time code to {slug}.{apps_domain}.
    // Not under /app*: nginx sends that prefix to Reverb.
    Route::get('/abrir/{project:slug}', OpenAppController::class)->name('apps.open');

    Route::middleware('can:admin')->prefix('admin')->name('admin.')->group(function (): void {
        Route::livewire('/usuarios', AdminUsersIndex::class)->name('users.index');
        Route::livewire('/grupos', AdminGroups::class)->name('groups');
        Route::livewire('/conexoes', AdminConnections::class)->name('connections');
        Route::livewire('/datasets', AdminDatasets::class)->name('datasets');
        Route::livewire('/queries', AdminNamedQueries::class)->name('queries');
        Route::livewire('/acessos', AdminDataGrants::class)->name('grants');
        Route::livewire('/feedback', AdminFeedback::class)->name('feedback');
        Route::livewire('/habilidades', AdminSkills::class)->name('skills');
    });
});
