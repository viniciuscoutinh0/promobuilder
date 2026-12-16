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
use App\Models\User;
use App\Models\Version;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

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

it('runs a routine on the preview as whoever asked, without telling the owner when it fails', function (): void {
    Mail::fake();
    $project = publishedFailingRoutine();
    $project->appRoutines()->delete();
    $editor = User::factory()->create();

    (new RunRoutineJob($project->id, 'estoque-baixo', AppEnvironment::Preview, $editor->id))->handle(app(RunRoutine::class), app(NotifyRoutineFailure::class));

    expect(RoutineRun::query()->sole())->environment->toBe(AppEnvironment::Preview)->trigger->toBe(RoutineTrigger::Manual)->user_id->toBe($editor->id);
    Mail::assertNothingQueued();
});

it('runs on the routines queue of the export worker, within its time', function (string $file): void {
    $job = new RunRoutineJob(1, 'estoque-baixo');
    $worker = Str::match('/\n  builder_export_worker:\n(?:    [^\n]*\n)*?    command: ([^\n]*)/', (string) file_get_contents(base_path($file)));

    expect($job->queue)->toBe(RunRoutineJob::QUEUE)
        ->and(explode(',', Str::match('/--queue=([\w,]+)/', $worker)))->toContain(RunRoutineJob::QUEUE)
        ->and($job->timeout)->toBeLessThan((int) Str::match('/--timeout=(\d+)/', $worker));
})->with(['compose.yaml', 'compose.override.yaml']);
