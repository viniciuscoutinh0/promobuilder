<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Exceptions\Publishing\AppAccessDenied;
use App\Exceptions\Publishing\AppSessionInvalid;
use App\Models\Project;
use App\Models\User;
use App\Services\Auth\HostSessionStore;
use Illuminate\Support\Facades\Cache;

/**
 * Checks an app session on every file request and picks the published build to serve.
 */
final readonly class ResolvePublishedBuild
{
    public const int CHECK_CACHE_SECONDS = 5;

    public function __construct(private HostSessionStore $sessions) {}

    /**
     * @return int Number of the published version, the build folder nginx serves.
     */
    public function handle(Project $project, string $token): int
    {
        $grant = $this->sessions->find(IssueAppCode::SCOPE, $token);

        if ($grant === null || $grant['project_id'] !== $project->id) {
            throw AppSessionInvalid::invalidToken();
        }

        // nginx asks on every file of the page; a short cache keeps that to one check per few seconds.
        // Losing access, a new publish or a rollback therefore takes effect within CHECK_CACHE_SECONDS.
        $checkKey = $this->sessions->sessionKey(IssueAppCode::SCOPE, $token).':check';
        $cached = Cache::get($checkKey);

        if (is_int($cached)) {
            return $cached;
        }

        $number = $project->publishedVersion()->value('number');

        if ($number === null) {
            throw AppAccessDenied::notPublished();
        }

        $user = User::query()->find($grant['user_id']);

        if ($user === null || ! $user->can('openApp', $project)) {
            throw AppAccessDenied::notAllowed();
        }

        Cache::put($checkKey, (int) $number, self::CHECK_CACHE_SECONDS);

        return (int) $number;
    }
}
