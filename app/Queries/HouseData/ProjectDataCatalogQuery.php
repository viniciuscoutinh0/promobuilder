<?php

declare(strict_types=1);

namespace App\Queries\HouseData;

use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;
use Illuminate\Database\Eloquent\Collection;

/**
 * Datasets and named queries the project may use now.
 */
final readonly class ProjectDataCatalogQuery
{
    /**
     * @return array{datasets: Collection<int, Dataset>, queries: Collection<int, NamedQuery>}
     */
    public function handle(Project $project): array
    {
        return [
            'datasets' => Dataset::query()->usableBy($project)->orderBy('name')->get(['id', 'db_connection_id', 'name', 'label', 'description', 'columns']),
            'queries' => NamedQuery::query()->usableBy($project)->orderBy('name')->get(['id', 'db_connection_id', 'name', 'label', 'description', 'parameters', 'columns']),
        ];
    }
}
