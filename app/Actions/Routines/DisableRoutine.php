<?php

declare(strict_types=1);

namespace App\Actions\Routines;

use App\Models\AppRoutine;
use App\Models\Project;

final readonly class DisableRoutine
{
    public function handle(Project $project, string $name): void
    {
        AppRoutine::query()->where('project_id', $project->id)->where('name', $name)->delete();
    }
}
