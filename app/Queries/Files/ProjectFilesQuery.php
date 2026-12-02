<?php

declare(strict_types=1);

namespace App\Queries\Files;

use App\Models\Project;
use App\Models\ProjectFile;
use Illuminate\Database\Eloquent\Collection;

final readonly class ProjectFilesQuery
{
    /**
     * The files of a project, newest first, without their extracted text.
     *
     * @return Collection<int, ProjectFile>
     */
    public function handle(Project $project): Collection
    {
        return $project->files()
            ->with('uploader:id,name')
            ->latest('created_at')
            ->latest('id')
            ->get(['id', 'project_id', 'uploaded_by', 'name', 'extension', 'kind', 'size', 'status', 'summary', 'error', 'created_at']);
    }
}
