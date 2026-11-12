<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Queries\Projects\ProjectsForUserQuery;

it('lists only projects the user is a member of, most recently updated first', function (): void {
    $user = User::factory()->create();
    $older = Project::factory()->for($user, 'owner')->create(['updated_at' => now()->subDay()]);
    $shared = Project::factory()->create(['updated_at' => now()]);
    ProjectMember::factory()->viewer()->for($shared)->for($user)->create();
    Project::factory()->create();

    $projects = app(ProjectsForUserQuery::class)->handle($user);

    expect($projects->pluck('id')->all())->toBe([$shared->id, $older->id]);
});
