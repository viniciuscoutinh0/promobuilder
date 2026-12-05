<?php

declare(strict_types=1);

use App\Actions\Projects\StopSharingProject;
use App\Models\Project;
use App\Models\ProjectMember;

it('takes the project away from the person and from no one else', function (): void {
    $project = Project::factory()->create();
    $removed = ProjectMember::factory()->for($project)->create()->user;
    $kept = ProjectMember::factory()->for($project)->create()->user;

    app(StopSharingProject::class)->handle($project, $removed);

    expect($removed->can('view', $project))->toBeFalse()
        ->and($kept->can('view', $project))->toBeTrue()
        ->and($project->owner->can('view', $project))->toBeTrue();
});
