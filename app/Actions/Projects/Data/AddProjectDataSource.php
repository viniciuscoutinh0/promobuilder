<?php

declare(strict_types=1);

namespace App\Actions\Projects\Data;

use App\Enums\SourceAccess;
use App\Exceptions\HouseData\DataSourceAccessMismatch;
use App\Exceptions\HouseData\DataSourceUnavailable;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\ProjectDataSource;
use Illuminate\Support\Facades\DB;

/**
 * The owner adds a free source to the project: it counts right away, with no admin (ADR 0020).
 */
final readonly class AddProjectDataSource
{
    public function handle(Project $project, Dataset|NamedQuery $source): ProjectDataSource
    {
        if (! $source->isAvailable()) {
            throw DataSourceUnavailable::inactive($source);
        }

        // Read again under the lock: an admin restricting the source at the same time sweeps the uses
        // into approvals, and a use written after that sweep would be lost.
        return DB::transaction(function () use ($project, $source): ProjectDataSource {
            // Only a free source: a use of an open one would outlive the admin taking it out of every project.
            $current = $source->newQuery()->lockForUpdate()->find($source->id) ?? throw DataSourceUnavailable::inactive($source);

            if ($current->access() !== SourceAccess::Free) {
                throw DataSourceAccessMismatch::notFree($source);
            }

            return ProjectDataSource::query()->firstOrCreate([
                'project_id' => $project->id,
                'grantable_type' => $source->getMorphClass(),
                'grantable_id' => $source->id,
            ]);
        });
    }
}
