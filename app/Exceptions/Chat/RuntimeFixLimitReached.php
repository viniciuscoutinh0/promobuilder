<?php

declare(strict_types=1);

namespace App\Exceptions\Chat;

use App\Models\Project;

final class RuntimeFixLimitReached extends ChatException
{
    private int $attempts = 0;

    public static function after(Project $project, int $attempts): self
    {
        $exception = new self("Project [{$project->id}] already had {$attempts} runtime fixes in a row.");
        $exception->attempts = $attempts;

        return $exception;
    }

    public function notice(): string
    {
        return "O erro continua depois de {$this->attempts} correções. Descreva no chat o que acontece no preview.";
    }
}
