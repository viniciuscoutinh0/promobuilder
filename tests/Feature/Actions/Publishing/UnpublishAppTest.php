<?php

declare(strict_types=1);

use App\Actions\Publishing\PublishVersion;
use App\Actions\Publishing\UnpublishApp;
use App\Models\Project;
use App\Models\Version;

it('takes the app offline and records it in the history', function (): void {
    $project = Project::factory()->create();
    app(PublishVersion::class)->handle(Version::factory()->for($project)->create(), $project->owner);

    app(UnpublishApp::class)->handle($project->refresh(), $project->owner);

    expect($project->refresh()->published_version_id)->toBeNull()
        ->and($project->deployments()->latest('id')->first()->version_id)->toBeNull();
});

it('does nothing when the app is not published', function (): void {
    $project = Project::factory()->create();

    app(UnpublishApp::class)->handle($project, $project->owner);

    expect($project->deployments()->count())->toBe(0);
});
