<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Actions\Auth\ResolveHostUser;
use App\Data\Apps\AppContextData;
use App\Data\Apps\AppManifestData;
use App\Enums\HostKind;
use App\Exceptions\Apps\AppForbidden;
use App\Exceptions\Apps\AppUnauthenticated;
use App\Exceptions\Auth\HostAccessDenied;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Models\Project;
use App\Queries\Apps\AppRolesQuery;

/**
 * Who calls the gateway from a preview or a published app, and the build the host serves them.
 */
final readonly class ResolveAppSession
{
    public function __construct(private ResolveHostUser $resolveUser, private AppRolesQuery $roles) {}

    public function handle(HostKind $host, Project $project, string $token): AppContextData
    {
        // Checked on every call, unlike the file check: data access must stop as soon as access does.
        try {
            $user = $this->resolveUser->handle($host, $project, $token);
        } catch (HostSessionInvalid) {
            throw AppUnauthenticated::sessionMissing();
        } catch (HostAccessDenied) {
            throw AppForbidden::noAccess();
        }

        $version = $host->servedVersion($project)->first(['versions.id', 'versions.app_config']);

        // A preview without a build yet still answers (no tables); an app nobody published does not.
        if ($version === null && $host === HostKind::App) {
            throw AppForbidden::notPublished();
        }

        /** @var array<string, mixed>|null $config */
        $config = $version?->app_config;

        $manifest = AppManifestData::fromArray($config);
        $environment = $host->environment();

        return new AppContextData($project, $user, $environment, $manifest, $version?->id,
            fn (): array => $this->roles->grants($project, $environment, $manifest, $user));
    }
}
