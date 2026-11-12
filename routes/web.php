<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\DevLoginController;
use App\Http\Controllers\Auth\EntraController;
use App\Livewire\Admin\Groups as AdminGroups;
use App\Livewire\Admin\Users\Index as AdminUsersIndex;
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
    Route::redirect('/', '/projetos')->name('home');
    Route::livewire('/projetos', ProjectsIndex::class)->name('projects.index');
    Route::livewire('/projetos/{project:slug}', ProjectsShow::class)->name('projects.show');
    Route::post('/sair', [EntraController::class, 'logout'])->name('logout');

    Route::middleware('can:admin')->prefix('admin')->name('admin.')->group(function (): void {
        Route::livewire('/usuarios', AdminUsersIndex::class)->name('users.index');
        Route::livewire('/grupos', AdminGroups::class)->name('groups');
    });
});
