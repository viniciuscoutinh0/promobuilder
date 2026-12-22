<?php

declare(strict_types=1);

use App\Actions\Routines\NotifyRoutineFailure;
use App\Mail\RoutineFailed;
use App\Models\RoutineRun;
use Illuminate\Support\Facades\Mail;

it('tells the owner once a day in Brasília per routine', function (): void {
    Mail::fake();
    $this->travelTo('2026-12-15 12:00:00');
    $run = RoutineRun::factory()->failed()->create();
    $other = RoutineRun::factory()->for($run->project)->failed()->create(['name' => 'outra']);

    app(NotifyRoutineFailure::class)->handle($run);
    $this->travelTo('2026-12-16 02:00:00'); // still the 15th in Brasília
    app(NotifyRoutineFailure::class)->handle($run);
    app(NotifyRoutineFailure::class)->handle($other);
    Mail::assertQueued(RoutineFailed::class, 2);

    $this->travelTo('2026-12-16 12:00:00');
    app(NotifyRoutineFailure::class)->handle($run);
    Mail::assertQueued(RoutineFailed::class, 3);
    Mail::assertQueued(RoutineFailed::class, fn (RoutineFailed $mail): bool => $mail->hasTo($run->project->owner->email));
});

it('tells nobody when the project was deleted during the run', function (): void {
    Mail::fake();
    $run = RoutineRun::factory()->failed('Boom')->create();
    $run->project->delete();

    app(NotifyRoutineFailure::class)->handle($run);

    Mail::assertNothingOutgoing();
});
