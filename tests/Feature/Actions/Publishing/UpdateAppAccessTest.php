<?php

declare(strict_types=1);

use App\Actions\Publishing\UpdateAppAccess;
use App\Enums\AppAccess;
use App\Models\Group;
use App\Models\Project;
use App\Models\User;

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

it('opens the app to the whole company', function (): void {
    $project = Project::factory()->create();

    app(UpdateAppAccess::class)->handle($project, AppAccess::Company, [], []);

    expect($project->refresh()->app_access)->toBe(AppAccess::Company);
});
