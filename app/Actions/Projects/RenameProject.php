<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Models\Project;

/**
 * Renames a project. The slug, and so the project's address, stays.
 */
final readonly class RenameProject
{
    public function handle(Project $project, string $name): Project
    {
        $project->update(['name' => $name]);

        return $project;
    }
}
