<?php

declare(strict_types=1);

namespace App\Exceptions\Files;

use App\Models\Project;

final class ProjectFilesBusy extends FilesException
{
    public static function for(Project $project): self
    {
        return new self("Another upload to project [{$project->id}] held the files lock for too long.");
    }
}
