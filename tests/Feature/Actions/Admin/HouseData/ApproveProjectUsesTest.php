<?php

declare(strict_types=1);

use App\Actions\Admin\HouseData\ApproveProjectUses;
use App\Enums\GrantStatus;
use App\Models\DataGrant;
use App\Models\Project;
use App\Models\ProjectDataSource;

it('turns the uses of the source into one approval per owner', function (): void {
    $use = ProjectDataSource::factory()->create();
    $owner = $use->project->owner;
    ProjectDataSource::factory()->for(Project::factory()->for($owner, 'owner'))->for($use->grantable, 'grantable')->create();
    $rejected = DataGrant::factory()->rejected()->for(ProjectDataSource::factory()->for($use->grantable, 'grantable')->create()->project->owner)
        ->for($use->grantable, 'grantable')->create();

    app(ApproveProjectUses::class)->handle($use->grantable);

    expect(DataGrant::query()->where('user_id', $owner->id)->sole()->status)->toBe(GrantStatus::Approved)
        ->and($rejected->refresh()->status)->toBe(GrantStatus::Approved)
        ->and(DataGrant::query()->count())->toBe(2)
        ->and(ProjectDataSource::query()->count())->toBe(0);
});
