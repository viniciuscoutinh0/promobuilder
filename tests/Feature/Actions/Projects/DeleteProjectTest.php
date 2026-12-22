<?php

declare(strict_types=1);

use App\Actions\Projects\DeleteProject;
use App\Actions\Publishing\PublishVersion;
use App\Enums\HostKind;
use App\Exceptions\Chat\GenerationInProgress;
use App\Models\AppRoutine;
use App\Models\Message;
use App\Models\Project;
use App\Models\Version;
use App\Queries\Projects\ProjectLinksForUserQuery;

it('takes the project off the lists and its hosts, and keeps its rows', function (): void {
    $project = Project::factory()->create();
    $message = Message::factory()->for($project)->create();

    app(DeleteProject::class)->handle($project, $project->owner);

    $this->assertSoftDeleted($project);
    expect($message->fresh())->not->toBeNull()
        ->and(app(ProjectLinksForUserQuery::class)->handle($project->owner))->toBeEmpty()
        ->and(HostKind::App->findProject($project->slug))->toBeNull()
        ->and(HostKind::Preview->findProject($project->public_id))->toBeNull();
});

it('unpublishes the app and stops its routines', function (): void {
    $project = Project::factory()->create();
    app(PublishVersion::class)->handle(Version::factory()->for($project)->create(), $project->owner);
    $routine = AppRoutine::factory()->for($project)->create(['next_run_at' => now()->addHour()]);

    app(DeleteProject::class)->handle($project, $project->owner);

    expect(Project::withTrashed()->find($project->id)->published_version_id)->toBeNull()
        ->and($project->deployments()->latest('id')->first()->version_id)->toBeNull()
        ->and($routine->refresh()->next_run_at)->toBeNull();
});

it('refuses while the agent is answering', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create(['status' => 'running']);

    expect(fn () => app(DeleteProject::class)->handle($project, $project->owner))->toThrow(GenerationInProgress::class);
    $this->assertNotSoftDeleted($project);
});
