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
            ->select(['id', 'project_id', 'name', 'extension', 'kind', 'size', 'status', 'path'])
            // Whether the agent reads it as text or sees it as a file, without loading the text.
            ->selectRaw('content is not null as has_text')
            ->get()
            ->keyBy('id');
    }
}
