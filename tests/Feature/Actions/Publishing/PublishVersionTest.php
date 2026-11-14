<?php

declare(strict_types=1);

use App\Actions\Publishing\PublishVersion;
use App\Exceptions\Publishing\VersionNotPublishable;
use App\Models\Project;
use App\Models\Version;

it('points the published app at the version and records the deployment', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create(['number' => 3]);

    $deployment = app(PublishVersion::class)->handle($version, $project->owner);

    expect($project->refresh()->published_version_id)->toBe($version->id)
        ->and($deployment->project_id)->toBe($project->id)
        ->and($deployment->version_id)->toBe($version->id)
        ->and($deployment->published_by)->toBe($project->owner->id);
});

it('refuses a version whose build did not succeed', function (string $state): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->{$state}()->create();

    expect(fn () => app(PublishVersion::class)->handle($version, $project->owner))
        ->toThrow(VersionNotPublishable::class);

    expect($project->refresh()->published_version_id)->toBeNull()
        ->and($project->deployments()->count())->toBe(0);
})->with(['pendingBuild', 'failedBuild']);
