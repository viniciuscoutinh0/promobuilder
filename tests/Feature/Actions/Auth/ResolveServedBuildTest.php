<?php

declare(strict_types=1);

use App\Actions\Auth\ResolveServedBuild;
use App\Actions\Publishing\PublishVersion;
use App\Actions\Publishing\UnpublishApp;
use App\Enums\AppAccess;
use App\Enums\HostKind;
use App\Exceptions\Auth\HostAccessDenied;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\Auth\HostSessionStore;

function projectWithVersionTwoPublished(array $attributes = []): Project
{
    $project = Project::factory()->create($attributes);
    Version::factory()->for($project)->create(['number' => 1]);
    $published = Version::factory()->for($project)->create(['number' => 2]);
    Version::factory()->for($project)->create(['number' => 3]);
    Version::factory()->for($project)->failedBuild()->create(['number' => 4]);
    app(PublishVersion::class)->handle($published, $project->owner);

    return $project->refresh();
}

it('serves the newest successful build on the preview and the published one on the app', function (): void {
    $project = projectWithVersionTwoPublished();
    $resolve = app(ResolveServedBuild::class);

    expect($resolve->handle(HostKind::Preview, $project, hostSession(HostKind::Preview, $project)))->toBe(3)
        ->and($resolve->handle(HostKind::App, $project, hostSession(HostKind::App, $project)))->toBe(2);
});

it('serves nothing while the preview has no successful build', function (): void {
    $project = Project::factory()->create();
    Version::factory()->for($project)->failedBuild()->create(['number' => 1]);

    expect(app(ResolveServedBuild::class)->handle(HostKind::Preview, $project, hostSession(HostKind::Preview, $project)))->toBeNull();
});

it('rejects a session of another project even right after a passing check', function (): void {
    $project = projectWithVersionTwoPublished();
    $token = hostSession(HostKind::App, $project);
    app(ResolveServedBuild::class)->handle(HostKind::App, $project, $token);

    expect(fn () => app(ResolveServedBuild::class)->handle(HostKind::App, projectWithVersionTwoPublished(), $token))
        ->toThrow(HostSessionInvalid::class);
});

it('denies the session once the user loses access', function (): void {
    $project = projectWithVersionTwoPublished(['app_access' => AppAccess::Company]);
    $token = hostSession(HostKind::App, $project, User::factory()->create());
    app(ResolveServedBuild::class)->handle(HostKind::App, $project, $token);
    $project->update(['app_access' => AppAccess::Restricted]);

    $this->travel(HostSessionStore::CHECK_CACHE_SECONDS + 1)->seconds();

    expect(fn () => app(ResolveServedBuild::class)->handle(HostKind::App, $project->refresh(), $token))->toThrow(HostAccessDenied::class);
});

it('stops serving once the app is taken offline', function (): void {
    $project = projectWithVersionTwoPublished();
    $token = hostSession(HostKind::App, $project);
    app(UnpublishApp::class)->handle($project, $project->owner);

    $this->travel(HostSessionStore::CHECK_CACHE_SECONDS + 1)->seconds();

    expect(app(ResolveServedBuild::class)->handle(HostKind::App, $project->refresh(), $token))->toBeNull();
});
