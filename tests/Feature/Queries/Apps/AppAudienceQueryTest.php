<?php

declare(strict_types=1);

use App\Enums\AppAccess;
use App\Models\DeckSchedule;
use App\Models\Group;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Queries\Apps\AppAudienceQuery;

it('lists exactly the people the openApp ability lets in', function (): void {
    $project = Project::factory()->deck()->create(['app_access' => AppAccess::Restricted]);
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;
    $chosenViewer = ProjectMember::factory()->viewer()->for($project)->create()->user;
    $project->appUsers()->attach($chosenViewer);
    $chosen = User::factory()->create();
    $project->appUsers()->attach($chosen);
    $group = Group::factory()->create();
    $inGroup = User::factory()->create();
    $group->users()->attach($inGroup);
    $project->appGroups()->attach($group);
    $admin = User::factory()->admin()->create();
    $editorElsewhere = ProjectMember::factory()->create()->user;
    $outsider = User::factory()->create();
    $otherGroup = Group::factory()->create();
    $otherGroup->users()->attach($outsider);

    $expected = collect([$project->owner_id, $editor->id, $chosenViewer->id, $chosen->id, $inGroup->id, $admin->id])->sort()->values()->all();

    expect(app(AppAudienceQuery::class)->users($project)->pluck('id')->sort()->values()->all())->toBe($expected);
    foreach ([$project->owner, $editor, $viewer, $chosenViewer, $chosen, $inGroup, $admin, $editorElsewhere, $outsider] as $user) {
        expect($user->can('openApp', $project))->toBe(in_array($user->id, $expected, true));
    }
});

it('lists everyone, and every group, when the whole company opens the deck', function (): void {
    $project = Project::factory()->deck()->create(['app_access' => AppAccess::Company]);
    $user = User::factory()->create();
    $group = Group::factory()->create();

    expect(app(AppAudienceQuery::class)->users($project)->whereKey($user->id)->exists())->toBeTrue()
        ->and(app(AppAudienceQuery::class)->groups($project)->pluck('id')->all())->toBe([$group->id])
        ->and($user->can('openApp', $project))->toBeTrue();
});

it('lists only the groups chosen for a restricted deck', function (): void {
    $project = Project::factory()->deck()->create(['app_access' => AppAccess::Restricted]);
    $chosen = Group::factory()->create();
    Group::factory()->create();
    $project->appGroups()->attach($chosen);

    expect(app(AppAudienceQuery::class)->groups($project)->pluck('id')->all())->toBe([$chosen->id]);
});

it('sends to the schedule\'s people and group members who still open the deck, once each', function (): void {
    $project = Project::factory()->deck()->create(['app_access' => AppAccess::Restricted]);
    $schedule = DeckSchedule::factory()->for($project)->create();
    [$ana, $bia, $gone, $notChosen] = User::factory()->count(4)->create();
    $group = Group::factory()->create();
    $group->users()->attach([$ana->id, $bia->id]);
    $project->appUsers()->attach([$ana->id, $notChosen->id]);
    $project->appGroups()->attach($group);
    $schedule->users()->attach([$ana->id, $gone->id]);
    $schedule->groups()->attach($group);

    expect(app(AppAudienceQuery::class)->recipients($schedule)->modelKeys())->toBe([$ana->id, $bia->id]);
});
