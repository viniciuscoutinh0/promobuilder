<?php

declare(strict_types=1);

use App\Actions\Publishing\PublishVersion;
use App\Actions\Publishing\RollbackPublication;
use App\Exceptions\Publishing\NothingToRollBack;
use App\Models\Project;
use App\Models\Version;

function publishNumbers(Project $project, array $numbers): array
{
    $versions = [];

    foreach ($numbers as $number) {
        $versions[$number] ??= Version::factory()->for($project)->create(['number' => $number]);
        app(PublishVersion::class)->handle($versions[$number], $project->owner);
    }

    return $versions;
}

it('goes back to the previously published version', function (): void {
    $project = Project::factory()->create();
    $versions = publishNumbers($project, [1, 2, 3]);

    $deployment = app(RollbackPublication::class)->handle($project, $project->owner);

    expect($deployment->version_id)->toBe($versions[2]->id)
        ->and($project->refresh()->published_version_id)->toBe($versions[2]->id);
});

it('keeps going back on repeated rollbacks instead of bouncing between two versions', function (): void {
    $project = Project::factory()->create();
    $versions = publishNumbers($project, [1, 2, 3]);

    app(RollbackPublication::class)->handle($project, $project->owner);
    app(RollbackPublication::class)->handle($project, $project->owner);

    expect($project->refresh()->published_version_id)->toBe($versions[1]->id);
});

it('skips versions that were never published', function (): void {
    $project = Project::factory()->create();
    $versions = publishNumbers($project, [1, 4]);
    Version::factory()->for($project)->create(['number' => 3]);

    app(RollbackPublication::class)->handle($project, $project->owner);

    expect($project->refresh()->published_version_id)->toBe($versions[1]->id);
});

it('refuses when there is no earlier published version', function (): void {
    $project = Project::factory()->create();
    publishNumbers($project, [1]);

    expect(fn () => app(RollbackPublication::class)->handle($project, $project->owner))
        ->toThrow(NothingToRollBack::class);
});

it('refuses while the app is offline', function (): void {
    $project = Project::factory()->create();

    expect(fn () => app(RollbackPublication::class)->handle($project, $project->owner))
        ->toThrow(NothingToRollBack::class);
});
