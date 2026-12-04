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
 * Turns the preview cookie into the gateway context: the user, the preview data environment and
 * the manifest of the build the preview serves.
 */
final readonly class ResolvePreviewAppSession
{
    public function __construct(private ResolveHostUser $resolveUser) {}

    public function handle(Project $project, string $token): AppContextData
    {
        // Checked on every call, unlike the file check: data access must stop as soon as access does.
        try {
            $user = $this->resolveUser->handle(HostKind::Preview, $project, $token);
        } catch (HostSessionInvalid) {
            throw AppUnauthenticated::sessionMissing();
        } catch (HostAccessDenied) {
            throw AppForbidden::noAccess();
        }

        /** @var array<string, mixed>|null $config */
        $config = HostKind::Preview->servedVersion($project)->first(['versions.app_config'])?->app_config;

        return new AppContextData($project, $user, AppEnvironment::Preview, AppManifestData::fromArray($config));
    }
}
