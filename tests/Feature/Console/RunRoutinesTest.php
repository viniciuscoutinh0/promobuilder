<?php

declare(strict_types=1);

use App\Jobs\RunRoutineJob;
use App\Models\AppRoutine;
use App\Models\Project;
use App\Models\RoutineRun;
use App\Models\Version;
use Illuminate\Support\Facades\Queue;

it('starts the due routines', function (): void {
    Queue::fake([RunRoutineJob::class]);
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create(['routines' => ['r' => [
        'description' => '', 'schedule' => ['frequency' => 'daily', 'time' => '08:00', 'weekday' => null, 'monthDay' => null],
        'read' => ['table' => 't', 'where' => []], 'onlyWithRows' => true, 'actions' => [],
    ]]]);
    $project->update(['published_version_id' => $version->id]);
    AppRoutine::factory()->for($project)->due()->create(['name' => 'r']);

    $this->artisan('promobuilder:run-routines')->assertSuccessful();

    Queue::assertPushed(RunRoutineJob::class, 1);
});

it('prunes the old runs', function (): void {
    RoutineRun::factory()->create(['created_at' => now()->subYear()]);

    $this->artisan('promobuilder:prune-routine-runs')->assertSuccessful();

    expect(RoutineRun::query()->count())->toBe(0);
});
