<?php

declare(strict_types=1);

namespace App\Exceptions\Files;

use App\Models\Project;

final class ProjectStorageFull extends FilesException
{
    public static function for(Project $project): self
    {
        return new self("Project [{$project->id}] has no room for this file.");
    }
}
