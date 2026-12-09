<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Exceptions\HouseData\DataSourceNotApproved;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Queries\HouseData\ProjectDataCatalogQuery;

/**
 * The company data a presentation's code names must be approved for the project (docs/design.md,
 * "Modo apresentação"). The gateway would refuse it anyway; the build says so first.
 */
final readonly class CheckDeckDataSources
{
    public function __construct(private ProjectDataCatalogQuery $catalog) {}

    /**
     * @param  array{queries: list<string>, datasets: list<string>}  $sources
     *
     * @throws DataSourceNotApproved
     */
    public function handle(Project $project, array $sources): void
    {
        $catalog = $this->catalog->handle($project);
        $queries = array_values(array_diff($sources['queries'], $catalog['queries']->map(fn (NamedQuery $query): string => $query->name)->all()));
        $datasets = array_values(array_diff($sources['datasets'], $catalog['datasets']->map(fn (Dataset $dataset): string => $dataset->name)->all()));

        if ($queries !== [] || $datasets !== []) {
            throw DataSourceNotApproved::for($queries, $datasets);
        }
    }
}
