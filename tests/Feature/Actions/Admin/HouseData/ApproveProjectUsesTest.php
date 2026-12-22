<?php

declare(strict_types=1);

use App\Actions\Admin\HouseData\ApproveProjectUses;
use App\Enums\GrantStatus;
use App\Enums\SourceAccess;
use App\Models\DataGrant;
use App\Models\Project;
use App\Models\ProjectDataSource;

it('turns the uses of a source just restricted into one approval per owner', function (): void {
    $use = ProjectDataSource::factory()->create();
    $owner = $use->project->owner;
    ProjectDataSource::factory()->for(Project::factory()->for($owner, 'owner'))->for($use->grantable, 'grantable')->create();
    $rejected = DataGrant::factory()->rejected()->for(ProjectDataSource::factory()->for($use->grantable, 'grantable')->create()->project->owner)
        ->for($use->grantable, 'grantable')->create();

    $source = $use->grantable;
    $source->update(SourceAccess::Approval->flags());

    app(ApproveProjectUses::class)->handle($source);

    expect(DataGrant::query()->where('user_id', $owner->id)->sole()->status)->toBe(GrantStatus::Approved)
        ->and($rejected->refresh()->status)->toBe(GrantStatus::Approved)
        ->and(DataGrant::query()->count())->toBe(2)
        ->and(ProjectDataSource::query()->count())->toBe(0);
});

it('approves nobody for the use of a deleted project', function (): void {
    $use = ProjectDataSource::factory()->create();
    $use->project->delete();
    $source = $use->grantable;
    $source->update(SourceAccess::Approval->flags());

    app(ApproveProjectUses::class)->handle($source);

    expect(DataGrant::query()->count())->toBe(0);
});

it('leaves the uses alone when the save did not restrict the source', function (): void {
    $use = ProjectDataSource::factory()->create();
    $source = $use->grantable;
    $source->update(['label' => 'Outro nome']);

    app(ApproveProjectUses::class)->handle($source);

    expect(DataGrant::query()->count())->toBe(0)
        ->and(ProjectDataSource::query()->count())->toBe(1);
});
