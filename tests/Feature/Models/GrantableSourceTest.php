<?php

declare(strict_types=1);

use App\Enums\GrantStatus;
use App\Enums\SourceAccess;
use App\Models\DataGrant;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\ProjectDataSource;

function usableIn(Project $project): array
{
    return Dataset::query()->usableBy($project)->pluck('id')->all();
}

it('gives an open source to every project', function (): void {
    $open = Dataset::factory()->access(SourceAccess::Open)->create();

    expect(usableIn(Project::factory()->create()))->toBe([$open->id]);
});

it('gives a free source only to the projects that added it', function (): void {
    $free = Dataset::factory()->access(SourceAccess::Free)->create();
    $project = Project::factory()->create();
    ProjectDataSource::factory()->for($project)->for($free, 'grantable')->create();

    expect(usableIn($project))->toBe([$free->id])
        ->and(usableIn(Project::factory()->for($project->owner, 'owner')->create()))->toBe([]);
});

it('gives a restricted source to every project of the approved owner, and to no one else', function (): void {
    $restricted = Dataset::factory()->create();
    $project = Project::factory()->create();
    DataGrant::factory()->approved()->for($project->owner)->for($restricted, 'grantable')->create();

    expect(usableIn($project))->toBe([$restricted->id])
        ->and(usableIn(Project::factory()->for($project->owner, 'owner')->create()))->toBe([$restricted->id])
        ->and(usableIn(Project::factory()->create()))->toBe([]);
});

it('ignores a pending or rejected request', function (GrantStatus $status): void {
    $project = Project::factory()->create();
    DataGrant::factory()->for($project->owner)->create(['status' => $status]);

    expect(usableIn($project))->toBe([]);
})->with([GrantStatus::Pending, GrantStatus::Rejected]);

it('keeps an approval when the admin drops "Requer permissão"', function (): void {
    $source = Dataset::factory()->create();
    $project = Project::factory()->create();
    DataGrant::factory()->approved()->for($project->owner)->for($source, 'grantable')->create();

    $source->update(SourceAccess::Free->flags());

    expect(usableIn($project))->toBe([$source->id]);
});

it('applies the same rule to named queries', function (): void {
    $open = NamedQuery::factory()->access(SourceAccess::Open)->create();
    NamedQuery::factory()->create();

    expect(NamedQuery::query()->usableBy(Project::factory()->create())->pluck('id')->all())->toBe([$open->id]);
});

it('hides an inactive source whatever its access', function (): void {
    Dataset::factory()->access(SourceAccess::Open)->create(['is_active' => false]);

    expect(usableIn(Project::factory()->create()))->toBe([]);
});
