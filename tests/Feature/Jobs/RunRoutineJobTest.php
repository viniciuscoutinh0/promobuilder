<?php

declare(strict_types=1);

use App\Actions\Routines\NotifyRoutineFailure;
use App\Actions\Routines\RunRoutine;
use App\Enums\AppEnvironment;
use App\Enums\RoutineRunStatus;
use App\Enums\RoutineTrigger;
use App\Jobs\RunRoutineJob;
use App\Mail\RoutineFailed as RoutineFailedMail;
use App\Models\AppRoutine;
use App\Models\Project;
use App\Models\RoutineRun;
use App\Models\Version;
use Illuminate\Support\Facades\Mail;

usesTemporaryAppDatabases();

function publishedFailingRoutine(): Project
{
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create([
        'app_config' => ['tables' => [], 'queries' => []],
        'routines' => ['estoque-baixo' => [
            'description' => '',
            'schedule' => ['frequency' => 'daily', 'time' => '08:00', 'weekday' => null, 'monthDay' => null],
            'read' => ['table' => 'produtos', 'where' => []],
            'onlyWithRows' => true,
            'actions' => [],
        ]],
    ]);
    $project->update(['published_version_id' => $version->id]);
    AppRoutine::factory()->for($project)->create();

    return $project->refresh();
}

it('runs the routine as the project owner on the published app and tells them once a day when it fails', function (): void {
    Mail::fake();
    $project = publishedFailingRoutine();

    (new RunRoutineJob($project->id, 'estoque-baixo'))->handle(app(RunRoutine::class), app(NotifyRoutineFailure::class));
    (new RunRoutineJob($project->id, 'estoque-baixo'))->handle(app(RunRoutine::class), app(NotifyRoutineFailure::class));

    $runs = RoutineRun::query()->get();
    expect($runs)->toHaveCount(2)
        ->and($runs->first())->status->toBe(RoutineRunStatus::Failed)->user_id->toBe($project->owner_id)
        ->environment->toBe(AppEnvironment::Production)->trigger->toBe(RoutineTrigger::Schedule);
    Mail::assertQueued(RoutineFailedMail::class, 1);
    Mail::assertQueued(RoutineFailedMail::class, fn (RoutineFailedMail $mail): bool => $mail->hasTo($project->owner->email));
});

it('does nothing for a project or routine that is gone or turned off', function (): void {
    Mail::fake();
    $project = publishedFailingRoutine();
    $off = publishedFailingRoutine();
    $off->appRoutines()->delete();
    (new RunRoutineJob($off->id, 'estoque-baixo'))->handle(app(RunRoutine::class), app(NotifyRoutineFailure::class));

    (new RunRoutineJob($project->id, 'outra'))->handle(app(RunRoutine::class), app(NotifyRoutineFailure::class));
    (new RunRoutineJob(999, 'estoque-baixo'))->handle(app(RunRoutine::class), app(NotifyRoutineFailure::class));

    expect(RoutineRun::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});
