<?php

declare(strict_types=1);

use App\Enums\AppAccess;
use App\Enums\AppEnvironment;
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

it('lets only the owner request company data for a project', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;

    expect($project->owner->can('chooseData', $project))->toBeTrue()
        ->and($editor->can('chooseData', $project))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('chooseData', $project))->toBeFalse();
});

it('lets only the owner turn the app emails on and off', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;

    expect($project->owner->can('manageEmails', $project))->toBeTrue()
        ->and($editor->can('manageEmails', $project))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('manageEmails', $project))->toBeFalse();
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

it('opens a company-wide or public app to every signed in user', function (AppAccess $access): void {
    $project = Project::factory()->create(['app_access' => $access]);

    expect(User::factory()->create()->can('openApp', $project))->toBeTrue();
})->with([AppAccess::Company, AppAccess::Public]);

it('shows preview data to owners and editors, production data to owners and admins', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;
    $admin = User::factory()->admin()->create();
    $preview = AppEnvironment::Preview;
    $production = AppEnvironment::Production;

    expect($project->owner->can('viewAppData', [$project, $preview]))->toBeTrue()
        ->and($editor->can('viewAppData', [$project, $preview]))->toBeTrue()
        ->and($viewer->can('viewAppData', [$project, $preview]))->toBeFalse()
        ->and($project->owner->can('viewAppData', [$project, $production]))->toBeTrue()
        ->and($admin->can('viewAppData', [$project, $production]))->toBeTrue()
        ->and($editor->can('viewAppData', [$project, $production]))->toBeFalse()
        ->and(User::factory()->create()->can('viewAppData', [$project, $preview]))->toBeFalse();
});

it('lets owners and admins download the database file, and only owners reset the preview data', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $admin = User::factory()->admin()->create();

    expect($project->owner->can('downloadAppData', $project))->toBeTrue()
        ->and($admin->can('downloadAppData', $project))->toBeTrue()
        ->and($editor->can('downloadAppData', $project))->toBeFalse()
        ->and($project->owner->can('resetPreviewData', $project))->toBeTrue()
        ->and($editor->can('resetPreviewData', $project))->toBeFalse()
        ->and($admin->can('resetPreviewData', $project))->toBeFalse();
});

it('lets owners and editors edit preview data, only owners production data and restores', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $admin = User::factory()->admin()->create();
    $preview = AppEnvironment::Preview;
    $production = AppEnvironment::Production;

    expect($project->owner->can('editAppData', [$project, $preview]))->toBeTrue()
        ->and($editor->can('editAppData', [$project, $preview]))->toBeTrue()
        ->and($project->owner->can('editAppData', [$project, $production]))->toBeTrue()
        ->and($editor->can('editAppData', [$project, $production]))->toBeFalse()
        ->and($admin->can('editAppData', [$project, $production]))->toBeFalse()
        ->and($project->owner->can('restoreAppData', $project))->toBeTrue()
        ->and($admin->can('restoreAppData', $project))->toBeFalse()
        ->and($admin->can('limitAppData', $project))->toBeTrue()
        ->and($project->owner->can('limitAppData', $project))->toBeFalse();
});

it('lets only the owner choose whom the project is shared with', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;

    expect($project->owner->can('manageMembers', $project))->toBeTrue()
        ->and($editor->can('manageMembers', $project))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('manageMembers', $project))->toBeFalse();
});

it('lets nobody manage the emails or app roles of a presentation', function (): void {
    $deck = Project::factory()->deck()->create();

    expect($deck->owner->can('manageEmails', $deck))->toBeFalse()
        ->and($deck->owner->can('manageAppRoles', $deck))->toBeFalse();
});

it('lets the owner and editors of a deck manage its schedules, and nobody else', function (): void {
    $deck = Project::factory()->deck()->create();
    $editor = ProjectMember::factory()->for($deck)->create()->user;
    $viewer = ProjectMember::factory()->viewer()->for($deck)->create()->user;
    $app = Project::factory()->create();

    expect($deck->owner->can('manageDeckSchedules', $deck))->toBeTrue()
        ->and($editor->can('manageDeckSchedules', $deck))->toBeTrue()
        ->and($viewer->can('manageDeckSchedules', $deck))->toBeFalse()
        ->and(User::factory()->create()->can('manageDeckSchedules', $deck))->toBeFalse()
        ->and($app->owner->can('manageDeckSchedules', $app))->toBeFalse();
});

it('lets only the owner of an app turn its routines on and off', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $deck = Project::factory()->deck()->create();

    expect($project->owner->can('manageRoutines', $project))->toBeTrue()
        ->and($editor->can('manageRoutines', $project))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('manageRoutines', $project))->toBeFalse()
        ->and($deck->owner->can('manageRoutines', $deck))->toBeFalse();
});

it('lets the owner and editors of an app run its routines on the preview, and nobody else', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;
    $deck = Project::factory()->deck()->create();

    expect($project->owner->can('runRoutines', $project))->toBeTrue()
        ->and($editor->can('runRoutines', $project))->toBeTrue()
        ->and($viewer->can('runRoutines', $project))->toBeFalse()
        ->and(User::factory()->create()->can('runRoutines', $project))->toBeFalse()
        ->and($deck->owner->can('runRoutines', $deck))->toBeFalse();
});

it('lets only the owner delete a project', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;

    expect($project->owner->can('delete', $project))->toBeTrue()
        ->and($editor->can('delete', $project))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('delete', $project))->toBeFalse();
});

it('denies everything on a deleted project, to its owner and admins too', function (string $ability): void {
    $project = Project::factory()->create();
    $project->delete();

    expect($project->owner->can($ability, $project))->toBeFalse()
        ->and(User::factory()->admin()->create()->can($ability, $project))->toBeFalse();
})->with(['view', 'update', 'openApp', 'delete']);
