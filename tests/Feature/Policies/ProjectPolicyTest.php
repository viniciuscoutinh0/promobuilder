<?php

declare(strict_types=1);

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
