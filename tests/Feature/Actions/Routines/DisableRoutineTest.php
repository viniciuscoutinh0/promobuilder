<?php

declare(strict_types=1);

use App\Actions\Routines\DisableRoutine;
use App\Models\AppRoutine;

it('turns a routine off', function (): void {
    $routine = AppRoutine::factory()->create();

    app(DisableRoutine::class)->handle($routine->project, $routine->name);

    expect(AppRoutine::query()->count())->toBe(0);
});
