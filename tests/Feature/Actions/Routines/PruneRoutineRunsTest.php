<?php

declare(strict_types=1);

use App\Actions\Routines\PruneRoutineRuns;
use App\Models\RoutineRun;

it('deletes the runs older than their retention and keeps the newer', function (): void {
    $old = RoutineRun::factory()->create(['created_at' => now()->subDays(RoutineRun::KEEP_DAYS + 1)]);
    $kept = RoutineRun::factory()->create(['created_at' => now()->subDays(RoutineRun::KEEP_DAYS - 1)]);

    expect(app(PruneRoutineRuns::class)->handle())->toBe(1)
        ->and(RoutineRun::query()->pluck('id')->all())->toBe([$kept->id]);
});
