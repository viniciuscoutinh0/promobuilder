<?php

declare(strict_types=1);

namespace App\Exceptions\Files;

use App\Enums\UploadRefusal;
use App\Models\Project;

final class ProjectStorageFull extends UploadRefused
{
    public static function for(Project $project): self
    {
        return new self("Project [{$project->id}] has no room for this file.");
    }

    public function reason(): UploadRefusal
    {
        return UploadRefusal::StorageFull;
    }
}
