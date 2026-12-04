<?php

declare(strict_types=1);

namespace App\Exceptions\Chat;

use App\Models\Project;

final class GenerationInProgress extends ChatException
{
    public static function for(Project $project): self
    {
        return new self("Project [{$project->id}] already has a generation in progress.");
    }

    public function notice(): string
    {
        return 'Aguarde a resposta atual terminar.';
    }
}
