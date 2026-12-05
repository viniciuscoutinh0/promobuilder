<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\HostGrantData;
use App\Enums\HostKind;
use App\Models\Project;
use App\Models\User;
use App\Services\Auth\HostSessionStore;

/**
 * One-time code that carries the platform login over to a preview or app host (another origin).
 * The caller has checked that the user may open the host.
 */
final readonly class IssueHostCode
{
    public function __construct(private HostSessionStore $sessions) {}

    /**
     * @param  string  $path  Page of the host to open after sign-in; anything but a local path becomes "/".
     */
    public function handle(HostKind $host, Project $project, User $user, string $path = '/'): string
    {
        return $this->sessions->issueCode($host, new HostGrantData($project->id, $user->id, self::localPath($path)));
    }

    /**
     * Only a path on the same host: "//host" and "/\host" are read by browsers as another host.
     */
    private static function localPath(string $path): string
    {
        $isLocal = strlen($path) <= 2000
            && preg_match('#^/(?![/\\\\])#', $path) === 1
            && preg_match('/[\x00-\x1F\x7F]/', $path) === 0;

        return $isLocal ? $path : '/';
    }
}
