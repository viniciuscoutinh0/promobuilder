<?php

declare(strict_types=1);

namespace App\Queries\Files;

use App\Models\Project;
use App\Models\ProjectFile;
use Illuminate\Database\Eloquent\Collection;

final readonly class ProjectFilesByIdsQuery
{
    /**
     * Files of the project among the given ids (a deleted one is simply absent), keyed by id, with
     * `has_text`: whether text was extracted, so the agent's request decides how the model reads each
     * file (FileType::seenByModelAsFile) without loading the text.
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
            ->selectRaw('content is not null as has_text')
            ->get()
            ->keyBy('id');
    }
}
