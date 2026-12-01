<?php

declare(strict_types=1);

namespace App\Queries\HouseData;

use App\Enums\GrantStatus;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Datasets and named queries the project may use now (approved, active, active connection).
 */
final readonly class ProjectDataCatalogQuery
{
    /**
     * @return array{datasets: Collection<int, Dataset>, queries: Collection<int, NamedQuery>}
     */
    public function handle(Project $project): array
    {
        $usable = fn (Builder $query): Builder => $query
            ->where('is_active', true)
            ->whereHas('connection', fn (Builder $connection) => $connection->where('is_active', true))
            ->whereHas('grants', fn (Builder $grant) => $grant
                ->where('project_id', $project->id)
                ->where('status', GrantStatus::Approved->value))
            ->orderBy('name');

        return [
            'datasets' => $usable(Dataset::query())->get(['id', 'db_connection_id', 'name', 'label', 'description', 'columns']),
            'queries' => $usable(NamedQuery::query())->get(['id', 'db_connection_id', 'name', 'label', 'description', 'parameters', 'columns']),
        ];
    }
}
