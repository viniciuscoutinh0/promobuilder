<?php

declare(strict_types=1);

use App\Enums\AppEnvironment;
use App\Http\Controllers\Auth\DevLoginController;
use App\Http\Controllers\Auth\EntraController;
use App\Http\Controllers\Projects\AppDataDownloadController;
use App\Http\Controllers\Projects\HomeController;
use App\Http\Controllers\Projects\ProjectFileDownloadController;
use App\Http\Controllers\Projects\ProjectThumbnailController;
use App\Http\Controllers\Publishing\OpenAppController;
use App\Livewire\Admin\Assessments as AdminAssessments;
use App\Livewire\Admin\Chats\Index as AdminChatsIndex;
use App\Livewire\Admin\Chats\Show as AdminChatsShow;
use App\Livewire\Admin\Connections as AdminConnections;
use App\Livewire\Admin\DataGrants as AdminDataGrants;
use App\Livewire\Admin\Datasets as AdminDatasets;
use App\Livewire\Admin\Emails as AdminEmails;
use App\Livewire\Admin\Feedback as AdminFeedback;
use App\Livewire\Admin\Groups as AdminGroups;
use App\Livewire\Admin\Models as AdminModels;
use App\Livewire\Admin\Nakanos as AdminNakanos;
use App\Livewire\Admin\NamedQueries as AdminNamedQueries;
use App\Livewire\Admin\Skills as AdminSkills;
use App\Livewire\Admin\Users\Index as AdminUsersIndex;
use App\Livewire\Projects\Create as ProjectsCreate;
use App\Livewire\Projects\Index as ProjectsIndex;
use App\Livewire\Projects\Show as ProjectsShow;
use App\Services\AppData\AppSchemaRules;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::view('/login', 'auth.login')->name('login');
    Route::get('/auth/microsoft/redirect', [EntraController::class, 'redirect'])->name('auth.microsoft.redirect');
    Route::get('/auth/microsoft/callback', [EntraController::class, 'callback'])->name('auth.microsoft.callback');
});

// Public landing page of the AI event: open to anyone, signed in or not.
Route::view('/events/ai', 'events.ai')->name('events.ai');

if (config('promobuilder.dev_login') && app()->environment('local')) {
    Route::get('/dev/login/{user}', DevLoginController::class)->name('dev.login');
}

Route::middleware('auth')->group(function (): void {
    Route::get('/', HomeController::class)->name('home');
    Route::livewire('/new', ProjectsCreate::class)->name('projects.create');
    Route::livewire('/projects', ProjectsIndex::class)->name('projects.index');
    Route::livewire('/projects/{project:slug}', ProjectsShow::class)->name('projects.show');
    Route::prefix('/projects/{project:slug}/database/{environment}')
        ->where(['environment' => implode('|', array_column(AppEnvironment::cases(), 'value')), 'table' => AppSchemaRules::NAME])
        ->name('projects.data.')
        ->group(function (): void {
            // Each download writes a full copy of the database first.
            Route::get('/download', [AppDataDownloadController::class, 'database'])->middleware('throttle:6,1')->name('download');
            Route::get('/{table}/csv', [AppDataDownloadController::class, 'csv'])->middleware(['signed', 'throttle:30,1'])->name('csv');
        });
    // The file must belong to the project in the address (scoped binding).
    Route::get('/projects/{project:slug}/files/{file}', ProjectFileDownloadController::class)
        ->scopeBindings()->name('projects.files.download');
    Route::get('/projects/{project:slug}/thumbnail', ProjectThumbnailController::class)->name('projects.thumbnail');
    Route::post('/logout', [EntraController::class, 'logout'])->name('logout');
    // Sign-in hop to a published app: hands a one-time code to {slug}.{apps_domain}.
    // Not under /app*: nginx sends that prefix to Reverb.
    Route::get('/open/{project:slug}', OpenAppController::class)->name('apps.open');

    Route::middleware('can:admin')->prefix('admin')->name('admin.')->group(function (): void {
        Route::livewire('/users', AdminUsersIndex::class)->name('users.index');
        Route::livewire('/groups', AdminGroups::class)->name('groups');
        Route::livewire('/assessments', AdminAssessments::class)->name('assessments');
        Route::livewire('/connections', AdminConnections::class)->name('connections');
        Route::livewire('/datasets', AdminDatasets::class)->name('datasets');
        Route::livewire('/queries', AdminNamedQueries::class)->name('queries');
        Route::livewire('/grants', AdminDataGrants::class)->name('grants');
        Route::livewire('/feedback', AdminFeedback::class)->name('feedback');
        Route::livewire('/skills', AdminSkills::class)->name('skills');
        Route::livewire('/models', AdminModels::class)->name('models');
        Route::livewire('/nakanos', AdminNakanos::class)->name('nakanos');
        Route::livewire('/emails', AdminEmails::class)->name('emails');
        Route::livewire('/chats', AdminChatsIndex::class)->name('chats.index');
        Route::livewire('/chats/{answer}', AdminChatsShow::class)->name('chats.show');
    });
});
