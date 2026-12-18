<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\HostKind;
use App\Models\Project;
use App\Services\Auth\HostSessionStore;

/**
 * Signs one browser out of a project's preview or app host (pb.auth.signOut()). The platform login
 * stays, so "Entrar" signs the person back in at once.
 */
final readonly class EndHostSession
{
    public function __construct(private HostSessionStore $sessions) {}

    public function handle(HostKind $host, Project $project, string $token): void
    {
        if ($token !== '') {
            $this->sessions->end($host, $token, $project->id);
        }
    }
}
