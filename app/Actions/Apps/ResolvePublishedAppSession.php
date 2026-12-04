<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Actions\Publishing\IssueAppCode;
use App\Data\Apps\AppContextData;
use App\Data\Apps\AppManifestData;
use App\Enums\AppEnvironment;
use App\Exceptions\Apps\AppForbidden;
use App\Exceptions\Apps\AppUnauthenticated;
use App\Models\Project;
use App\Models\User;
use App\Services\Auth\HostSessionStore;

/**
 * Turns the published app's cookie into the gateway context: the user, the production data
 * environment and the manifest of the published version.
 */
final readonly class ResolvePublishedAppSession
{
    public function __construct(private HostSessionStore $sessions) {}

    public function handle(Project $project, string $token): AppContextData
    {
        $grant = $this->sessions->find(IssueAppCode::SCOPE, $token);

        if ($grant === null || $grant['project_id'] !== $project->id) {
            throw AppUnauthenticated::sessionMissing();
        }

        $version = $project->publishedVersion()->first(['id', 'app_config'])
            ?? throw AppForbidden::notPublished();

        // Checked on every call, unlike the file check: data access must stop as soon as access does.
        $user = User::query()->find($grant['user_id']);

        if ($user === null || ! $user->can('openApp', $project)) {
            throw AppForbidden::noAccess();
        }

        return new AppContextData($project, $user, AppEnvironment::Production, AppManifestData::fromArray($version->app_config));
    }
}
