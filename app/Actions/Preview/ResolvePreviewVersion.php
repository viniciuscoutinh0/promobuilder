<?php

declare(strict_types=1);

namespace App\Actions\Preview;

use App\Enums\BuildStatus;
use App\Exceptions\Preview\PreviewAccessDenied;
use App\Models\Project;
use App\Models\User;
use App\Services\Auth\HostSessionStore;
use Illuminate\Support\Facades\Cache;

/**
 * Checks a preview session on every request and picks the build to serve.
 */
final readonly class ResolvePreviewVersion
{
    public const int CHECK_CACHE_SECONDS = 5;

    public function __construct(private HostSessionStore $sessions) {}

    /**
     * @return int|null The newest successfully built version number, or null when none exists yet.
     */
    public function handle(Project $project, string $token): ?int
    {
        $grant = $this->sessions->find(IssuePreviewCode::SCOPE, $token);

        if ($grant === null || $grant['project_id'] !== $project->id) {
            throw PreviewAccessDenied::invalidToken();
        }

        // nginx asks on every file of the page; a short cache keeps that to one check per few seconds.
        // Losing access therefore takes effect within CHECK_CACHE_SECONDS.
        $cached = Cache::get($this->sessions->sessionKey(IssuePreviewCode::SCOPE, $token).':check');

        if (is_array($cached)) {
            return $cached['version'];
        }

        $user = User::query()->find($grant['user_id']);

        if ($user === null || ! $user->can('view', $project)) {
            throw PreviewAccessDenied::notAllowed();
        }

        $number = $project->versions()
            ->where('build_status', BuildStatus::Succeeded->value)
            ->max('number');
        $version = $number === null ? null : (int) $number;

        Cache::put($this->sessions->sessionKey(IssuePreviewCode::SCOPE, $token).':check', ['version' => $version], self::CHECK_CACHE_SECONDS);

        return $version;
    }
}
