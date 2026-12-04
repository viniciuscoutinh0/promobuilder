<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Actions\Preview\IssuePreviewCode;
use App\Data\Apps\AppContextData;
use App\Data\Apps\AppManifestData;
use App\Enums\AppEnvironment;
use App\Enums\BuildStatus;
use App\Exceptions\Apps\AppForbidden;
use App\Exceptions\Apps\AppUnauthenticated;
use App\Models\Project;
use App\Models\User;
use App\Services\Auth\HostSessionStore;

/**
 * Turns the preview cookie into the gateway context: the user, the preview data environment and
 * the manifest of the build being served (the newest successful one, as /__pb/check picks).
 */
final readonly class ResolvePreviewAppSession
{
    public function __construct(private HostSessionStore $sessions) {}

    public function handle(Project $project, string $token): AppContextData
    {
        $grant = $this->sessions->find(IssuePreviewCode::SCOPE, $token);

        if ($grant === null || $grant['project_id'] !== $project->id) {
            throw AppUnauthenticated::sessionMissing();
        }

        // Checked on every call, unlike the file check: data access must stop as soon as access does.
        $user = User::query()->find($grant['user_id']);

        if ($user === null || ! $user->can('view', $project)) {
            throw AppForbidden::noAccess();
        }

        /** @var array<string, mixed>|null $config */
        $config = $project->versions()
            ->where('build_status', BuildStatus::Succeeded->value)
            ->orderByDesc('number')
            ->first(['app_config'])
            ?->app_config;

        return new AppContextData($project, $user, AppEnvironment::Preview, AppManifestData::fromArray($config));
    }
}
