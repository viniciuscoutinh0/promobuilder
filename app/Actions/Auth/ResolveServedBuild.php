<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\HostKind;
use App\Exceptions\Auth\HostAccessDenied;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Models\Project;
use App\Services\Auth\HostSessionStore;

/**
 * Checks a host session on every file request (nginx auth_request) and picks the build to serve.
 */
final readonly class ResolveServedBuild
{
    public function __construct(
        private HostSessionStore $sessions,
        private ResolveHostUser $resolveUser,
    ) {}

    /**
     * @return int|null Number of the version whose build the host serves; null when there is none
     *                  (no successful build yet on the preview, not published on the app).
     *
     * @throws HostSessionInvalid
     * @throws HostAccessDenied
     */
    public function handle(HostKind $host, Project $project, string $token): ?int
    {
        return $this->sessions->rememberCheck($host, $token, $project->id, function () use ($host, $project, $token): ?int {
            $this->resolveUser->handle($host, $project, $token);
            $number = $host->servedVersion($project)->value('number');

            return $number === null ? null : (int) $number;
        });
    }
}
