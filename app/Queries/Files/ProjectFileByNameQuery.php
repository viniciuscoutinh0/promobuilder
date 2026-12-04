<?php

declare(strict_types=1);

namespace App\Queries\Files;

use App\Models\Project;
use App\Models\ProjectFile;
use Illuminate\Support\Str;

final readonly class ProjectFileByNameQuery
{
    public function handle(Project $project, string $name): ?ProjectFile
    {
        return $project->files()
            ->whereRaw('lower(name) = ?', [Str::lower(trim($name))])
            ->latest('id')
            ->first();
    }
}
