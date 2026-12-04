<?php

declare(strict_types=1);

use App\Actions\Auth\ResolveHostUser;
use App\Enums\AppAccess;
use App\Enums\HostKind;
use App\Enums\ProjectRole;
use App\Exceptions\Auth\HostAccessDenied;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Models\Project;
use App\Models\User;

it('returns the user of a valid session', function (HostKind $host): void {
    $project = Project::factory()->create();

    expect(app(ResolveHostUser::class)->handle($host, $project, hostSession($host, $project))->id)->toBe($project->owner_id);
})->with(HostKind::cases());

it('rejects a missing token, a token of another project and a session of the other kind of host', function (): void {
    $project = Project::factory()->create();
    $resolve = app(ResolveHostUser::class);

    expect(fn () => $resolve->handle(HostKind::Preview, $project, ''))->toThrow(HostSessionInvalid::class)
        ->and(fn () => $resolve->handle(HostKind::Preview, Project::factory()->create(), hostSession(HostKind::Preview, $project)))->toThrow(HostSessionInvalid::class)
        ->and(fn () => $resolve->handle(HostKind::App, $project, hostSession(HostKind::Preview, $project)))->toThrow(HostSessionInvalid::class);
});

it('denies a preview session once the user loses access to the project', function (): void {
    $project = Project::factory()->create();
    $member = User::factory()->create();
    $membership = $project->members()->create(['user_id' => $member->id, 'role' => ProjectRole::Viewer]);
    $token = hostSession(HostKind::Preview, $project, $member);

    $membership->delete();

    expect(fn () => app(ResolveHostUser::class)->handle(HostKind::Preview, $project, $token))->toThrow(HostAccessDenied::class);
});

it('denies an app session once the user may no longer open the app', function (): void {
    $project = Project::factory()->create(['app_access' => AppAccess::Company]);
    $user = User::factory()->create();
    $token = hostSession(HostKind::App, $project, $user);

    $project->update(['app_access' => AppAccess::Restricted]);

    expect(fn () => app(ResolveHostUser::class)->handle(HostKind::App, $project, $token))->toThrow(HostAccessDenied::class);
});
