<?php

declare(strict_types=1);

use App\Enums\AppEnvironment;
use App\Enums\RoutineTrigger;
use App\Jobs\RunRoutineJob;
use App\Livewire\Projects\Routines;
use App\Models\AppRoutine;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\RoutineRun;
use App\Models\Version;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

usesTemporaryAppDatabases();

function routineVersion(Project $project, array $routines = ['estoque-baixo']): Version
{
    return Version::factory()->for($project)->create([
        'app_config' => ['tables' => [], 'queries' => []],
        'routines' => array_fill_keys($routines, [
            'description' => 'Avisa compras do estoque baixo',
            'schedule' => ['frequency' => 'weekly', 'time' => '08:00', 'weekday' => 1, 'monthDay' => null],
            'read' => ['table' => 'produtos', 'where' => []],
            'onlyWithRows' => true,
            'actions' => [],
        ]),
    ]);
}

it('lists the routines of the latest build with their schedule, and asks to publish one not yet published', function (): void {
    $project = Project::factory()->create();
    routineVersion($project);

    Livewire::actingAs($project->owner)->test(Routines::class, ['project' => $project])
        ->assertSee('estoque-baixo')
        ->assertSee('Avisa compras do estoque baixo')
        ->assertSee('Toda segunda-feira às 08:00')
        ->assertSee('Publique para ligar');
});

it('lets the owner turn a published routine on and off', function (): void {
    $project = Project::factory()->create();
    $project->update(['published_version_id' => routineVersion($project)->id]);

    Livewire::actingAs($project->owner)->test(Routines::class, ['project' => $project])
        ->call('enable', 'estoque-baixo')
        ->assertSee('Desligar');
    expect(AppRoutine::query()->sole()->name)->toBe('estoque-baixo');

    Livewire::actingAs($project->owner)->test(Routines::class, ['project' => $project])
        ->call('disable', 'estoque-baixo');
    expect(AppRoutine::query()->count())->toBe(0);
});

it('refuses editors turning routines on', function (): void {
    $project = Project::factory()->create();
    $project->update(['published_version_id' => routineVersion($project)->id]);
    $editor = ProjectMember::factory()->for($project)->create()->user;

    Livewire::actingAs($editor)->test(Routines::class, ['project' => $project])
        ->assertDontSee('Ligar')
        ->call('enable', 'estoque-baixo')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === Routines::ONLY_OWNER);
    expect(AppRoutine::query()->count())->toBe(0);
});

it('queues a routine on the preview for an editor and shows the run once it ends', function (): void {
    Queue::fake([RunRoutineJob::class]);
    $project = Project::factory()->create();
    routineVersion($project);
    $editor = ProjectMember::factory()->for($project)->create()->user;

    $component = Livewire::actingAs($editor)->test(Routines::class, ['project' => $project])
        ->call('runNow', 'estoque-baixo')
        ->assertSet('waitingForRun', true)
        ->assertSee('Executando');

    Queue::assertPushed(RunRoutineJob::class, fn (RunRoutineJob $job): bool => $job->environment === AppEnvironment::Preview && $job->userId === $editor->id);

    RoutineRun::factory()->for($project)->failed()->create(['environment' => AppEnvironment::Preview, 'trigger' => RoutineTrigger::Manual, 'user_id' => $editor->id]);
    $component->call('checkRun')->assertSet('waitingForRun', false)->assertSee('Falhou');
});

it('refuses viewers running routines', function (): void {
    $project = Project::factory()->create();
    routineVersion($project);
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Routines::class, ['project' => $project])
        ->assertDontSee('Executar no preview')
        ->call('runNow', 'estoque-baixo')
        ->assertSet('waitingForRun', false);
});
