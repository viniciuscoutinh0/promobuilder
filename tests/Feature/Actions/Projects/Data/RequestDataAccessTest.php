<?php

declare(strict_types=1);

use App\Actions\Projects\Data\RequestDataAccess;
use App\Enums\GrantStatus;
use App\Exceptions\HouseData\DataSourceUnavailable;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\ProjectDataGrant;

it('opens a pending request for a dataset', function (): void {
    $project = Project::factory()->create();
    $dataset = Dataset::factory()->create();

    $grant = app(RequestDataAccess::class)->handle($project, $project->owner, $dataset, 'Mostrar o catálogo');

    expect($grant->refresh())
        ->status->toBe(GrantStatus::Pending)
        ->grantable_type->toBe('dataset')
        ->grantable_id->toBe($dataset->id)
        ->requested_by->toBe($project->owner_id)
        ->reason->toBe('Mostrar o catálogo');
});

it('reopens a rejected request instead of duplicating it', function (): void {
    $project = Project::factory()->create();
    $query = NamedQuery::factory()->create();
    $rejected = ProjectDataGrant::factory()->rejected()->for($project)->create(['grantable_type' => 'named_query', 'grantable_id' => $query->id]);

    $grant = app(RequestDataAccess::class)->handle($project, $project->owner, $query, 'De novo');

    expect($grant->id)->toBe($rejected->id)
        ->and($grant->refresh()->status)->toBe(GrantStatus::Pending)
        ->and($grant->decided_at)->toBeNull()
        ->and(ProjectDataGrant::query()->count())->toBe(1);
});

it('keeps an approved grant as it is', function (): void {
    $project = Project::factory()->create();
    $approved = ProjectDataGrant::factory()->approved()->for($project)->create();

    $grant = app(RequestDataAccess::class)->handle($project, $project->owner, $approved->grantable, 'x');

    expect($grant->refresh()->status)->toBe(GrantStatus::Approved);
});

it('refuses inactive sources and sources on an inactive connection', function (Closure $source): void {
    $project = Project::factory()->create();

    expect(fn () => app(RequestDataAccess::class)->handle($project, $project->owner, $source(), 'x'))
        ->toThrow(DataSourceUnavailable::class);
})->with([
    'inactive source' => [fn (): Dataset => Dataset::factory()->create(['is_active' => false])],
    'inactive connection' => [fn (): Dataset => Dataset::factory()->for(DbConnection::factory()->inactive(), 'connection')->create()],
]);
