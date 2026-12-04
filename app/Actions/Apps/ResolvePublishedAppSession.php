<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Actions\Auth\ResolveHostUser;
use App\Data\Apps\AppContextData;
use App\Data\Apps\AppManifestData;
use App\Enums\AppEnvironment;
use App\Enums\HostKind;
use App\Exceptions\Apps\AppForbidden;
use App\Exceptions\Apps\AppUnauthenticated;
use App\Exceptions\Auth\HostAccessDenied;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Models\Project;

/**
 * Turns the published app's cookie into the gateway context: the user, the production data
 * environment and the manifest of the published version.
 */
final readonly class ResolvePublishedAppSession
{
    public function __construct(private ResolveHostUser $resolveUser) {}

    public function handle(Project $project, string $token): AppContextData
    {
        // Checked on every call, unlike the file check: data access must stop as soon as access does.
        try {
            $user = $this->resolveUser->handle(HostKind::App, $project, $token);
        } catch (HostSessionInvalid) {
            throw AppUnauthenticated::sessionMissing();
        } catch (HostAccessDenied) {
            throw AppForbidden::noAccess();
        }

        $version = $project->publishedVersion()->first(['id', 'app_config'])
            ?? throw AppForbidden::notPublished();

        return new AppContextData($project, $user, AppEnvironment::Production, AppManifestData::fromArray($version->app_config));
    }
}
