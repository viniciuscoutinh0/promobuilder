<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Exceptions\Publishing\AppAccessDenied;
use App\Models\Project;
use App\Models\User;
use App\Services\Auth\HostSessionStore;

/**
 * One-time code that carries the platform login over to the published app's host.
 */
final readonly class IssueAppCode
{
    public const string SCOPE = 'app';

    public const int TTL_SECONDS = 60;

    public function __construct(private HostSessionStore $sessions) {}

    /**
     * @param  string  $path  Page of the app to open after sign-in; anything but a local path becomes "/".
     */
    public function handle(Project $project, User $user, string $path): string
    {
        if ($project->published_version_id === null) {
            throw AppAccessDenied::notPublished();
        }

        if (! $user->can('openApp', $project)) {
            throw AppAccessDenied::notAllowed();
        }

        return $this->sessions->issueCode(self::SCOPE, [
            'project_id' => $project->id,
            'user_id' => $user->id,
            'path' => self::localPath($path),
        ], self::TTL_SECONDS);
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
