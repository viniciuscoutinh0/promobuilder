<?php

declare(strict_types=1);

use App\Livewire\Welcome;
use Livewire\Livewire;

it('renders the welcome page', function (): void {
    Livewire::test(Welcome::class)
        ->assertOk()
        ->assertSee('Um boilerplate para');
});

it('shows the versions actually installed in the project', function (): void {
    Livewire::test(Welcome::class)
        ->assertSee(PHP_VERSION)
        ->assertSee(ltrim(app()->version(), 'v'))
        ->assertSee(config('database.default'));
});

it('serves the welcome component at the home route', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSeeLivewire(Welcome::class);
});
