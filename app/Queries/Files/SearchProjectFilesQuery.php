<?php

declare(strict_types=1);

namespace App\Queries\Files;

use App\Enums\ProjectFileStatus;
use App\Models\Project;
use App\Models\ProjectFile;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

final readonly class SearchProjectFilesQuery
{
    /**
     * The ready files of the project whose text contains the term, ignoring case (ADR 0007: by word, not by meaning).
     *
     * @return Collection<int, ProjectFile>
     */
    public function handle(Project $project, string $term): Collection
    {
        return $project->files()
            ->where('status', ProjectFileStatus::Ready->value)
            ->whereNotNull('content')
            ->whereRaw('lower(content) like ?', ['%'.Str::lower(trim($term)).'%'])
            ->orderBy('name')
            ->get(['id', 'name', 'content']);
    }
}
