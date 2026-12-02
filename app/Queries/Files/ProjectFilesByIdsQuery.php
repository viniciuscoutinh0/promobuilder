<?php

declare(strict_types=1);

namespace App\Queries\Files;

use App\Models\Project;
use App\Models\ProjectFile;
use Illuminate\Database\Eloquent\Collection;

final readonly class ProjectFilesByIdsQuery
{
    /**
     * Files of the project among the given ids (a deleted one is simply absent), keyed by id.
     *
     * @param  list<int>  $ids
     * @return Collection<int, ProjectFile>
     */
    public function handle(Project $project, array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        return $project->files()
            ->whereKey($ids)
            ->get(['id', 'project_id', 'name', 'extension', 'kind', 'size', 'status'])
            ->keyBy('id');
    }
}
