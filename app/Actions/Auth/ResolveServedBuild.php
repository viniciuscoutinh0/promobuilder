<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\HostKind;
use App\Exceptions\Auth\HostAccessDenied;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Models\Project;
use App\Services\Auth\HostSessionStore;
use Illuminate\Support\Facades\Cache;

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
        // A public app (ADR 0024) serves its files to anyone: a session only matters to the gateway. The
        // answer is remembered per project, as a session's check is per session. Wrapped in an array:
        // Redis gives a bare number back as a string. The key differs from the bare-number one of before.
        if ($host->opensAnonymously($project)) {
            return Cache::remember("{$host->value}:served-build:{$project->id}", HostSessionStore::CHECK_CACHE_SECONDS, fn (): array => ['number' => $this->servedNumber($host, $project)])['number'];
        }

        return $this->sessions->rememberCheck($host, $token, $project->id, function () use ($host, $project, $token): ?int {
            $this->resolveUser->handle($host, $project, $token);

            return $this->servedNumber($host, $project);
        });
    }

    private function servedNumber(HostKind $host, Project $project): ?int
    {
        $number = $host->servedVersion($project)->value('number');

        return $number === null ? null : (int) $number;
    }
}
