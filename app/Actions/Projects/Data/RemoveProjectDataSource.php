<?php

declare(strict_types=1);

namespace App\Actions\Projects\Data;

use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;

/**
 * The owner takes a free source out of the project; the app stops reading it on the next call.
 */
final readonly class RemoveProjectDataSource
{
    public function handle(Project $project, Dataset|NamedQuery $source): void
    {
        $project->dataSources()
            ->where('grantable_type', $source->getMorphClass())
            ->where('grantable_id', $source->id)
            ->delete();
    }
}
