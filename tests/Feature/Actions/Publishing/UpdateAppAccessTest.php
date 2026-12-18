<?php

declare(strict_types=1);

use App\Actions\Publishing\UpdateAppAccess;
use App\Enums\AppAccess;
use App\Enums\HostKind;
use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use App\Services\Auth\HostSessionStore;

it('saves the access mode and the chosen users and groups', function (): void {
    $project = Project::factory()->create();
    $kept = User::factory()->create();
    $removed = User::factory()->create();
    $project->appUsers()->attach([$kept->id, $removed->id]);
    $group = Group::factory()->create();

    app(UpdateAppAccess::class)->handle($project, AppAccess::Restricted, [$kept->id], [$group->id]);

    expect($project->refresh()->app_access)->toBe(AppAccess::Restricted)
        ->and($project->appUsers()->pluck('users.id')->all())->toBe([$kept->id])
        ->and($project->appGroups()->pluck('groups.id')->all())->toBe([$group->id]);
});

it('signs everyone out of the app when it opens to anyone, so nobody stays identified without signing in again', function (): void {
    $project = Project::factory()->create(['app_access' => AppAccess::Company]);
    $app = hostSession(HostKind::App, $project);
    $preview = hostSession(HostKind::Preview, $project);
    $sessions = app(HostSessionStore::class);
    expect($sessions->find(HostKind::App, $app))->not->toBeNull();

    app(UpdateAppAccess::class)->handle($project, AppAccess::Public, [], []);

    expect($sessions->find(HostKind::App, $app))->toBeNull()
        ->and($sessions->find(HostKind::Preview, $preview))->not->toBeNull();
});

it('keeps app sessions when a public app stays public or closes', function (AppAccess $to): void {
    $project = Project::factory()->create(['app_access' => AppAccess::Public]);
    $app = hostSession(HostKind::App, $project);

    app(UpdateAppAccess::class)->handle($project, $to, [], []);

    expect(app(HostSessionStore::class)->find(HostKind::App, $app))->not->toBeNull();
})->with([AppAccess::Public, AppAccess::Company]);
