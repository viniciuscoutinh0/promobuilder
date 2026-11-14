<?php

declare(strict_types=1);

use App\Enums\AppAccess;
use App\Models\Group;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;

it('lets only admins, released users and members of creator groups create projects', function (): void {
    $plain = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $released = User::factory()->creator()->create();
    $grouped = User::factory()->create();
    Group::factory()->creators()->create()->users()->attach($grouped);
    $inPlainGroup = User::factory()->create();
    Group::factory()->create()->users()->attach($inPlainGroup);

    expect($plain->can('create', Project::class))->toBeFalse()
        ->and($admin->can('create', Project::class))->toBeTrue()
        ->and($released->can('create', Project::class))->toBeTrue()
        ->and($grouped->can('create', Project::class))->toBeTrue()
        ->and($inPlainGroup->can('create', Project::class))->toBeFalse();
});

it('lets members and admins view a project and denies outsiders', function (): void {
    $project = Project::factory()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    expect($project->owner->can('view', $project))->toBeTrue()
        ->and($viewer->can('view', $project))->toBeTrue()
        ->and(User::factory()->admin()->create()->can('view', $project))->toBeTrue()
        ->and(User::factory()->create()->can('view', $project))->toBeFalse();
});

it('lets owners and editors update a project but not viewers or admins outside it', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    expect($project->owner->can('update', $project))->toBeTrue()
        ->and($editor->can('update', $project))->toBeTrue()
        ->and($viewer->can('update', $project))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('update', $project))->toBeFalse();
});

it('lets only the owner delete a project', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;

    expect($project->owner->can('delete', $project))->toBeTrue()
        ->and($editor->can('delete', $project))->toBeFalse();
});

it('lets only the owner request company data for a project', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;

    expect($project->owner->can('requestData', $project))->toBeTrue()
        ->and($editor->can('requestData', $project))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('requestData', $project))->toBeFalse();
});

it('lets owners and editors publish but not viewers or admins outside the project', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    expect($project->owner->can('publish', $project))->toBeTrue()
        ->and($editor->can('publish', $project))->toBeTrue()
        ->and($viewer->can('publish', $project))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('publish', $project))->toBeFalse();
});

it('lets only the owner choose who opens the published app', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;

    expect($project->owner->can('manageAppAccess', $project))->toBeTrue()
        ->and($editor->can('manageAppAccess', $project))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('manageAppAccess', $project))->toBeFalse();
});

it('opens a restricted app only to owner, editors, admins and the chosen users and groups', function (): void {
    $project = Project::factory()->create(['app_access' => AppAccess::Restricted]);
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;
    $chosen = User::factory()->create();
    $project->appUsers()->attach($chosen);
    $group = Group::factory()->create();
    $inGroup = User::factory()->create();
    $group->users()->attach($inGroup);
    $project->appGroups()->attach($group);

    expect($project->owner->can('openApp', $project))->toBeTrue()
        ->and($editor->can('openApp', $project))->toBeTrue()
        ->and(User::factory()->admin()->create()->can('openApp', $project))->toBeTrue()
        ->and($chosen->can('openApp', $project))->toBeTrue()
        ->and($inGroup->can('openApp', $project))->toBeTrue()
        ->and($viewer->can('openApp', $project))->toBeFalse()
        ->and(User::factory()->create()->can('openApp', $project))->toBeFalse();
});

it('opens a company-wide app to every signed in user', function (): void {
    $project = Project::factory()->create(['app_access' => AppAccess::Company]);

    expect(User::factory()->create()->can('openApp', $project))->toBeTrue();
});
