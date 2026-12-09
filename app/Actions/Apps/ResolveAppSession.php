<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Actions\Auth\ResolveExportGrant;
use App\Actions\Auth\ResolveHostUser;
use App\Data\Apps\AppContextData;
use App\Data\Apps\AppManifestData;
use App\Enums\HostKind;
use App\Exceptions\Apps\AppForbidden;
use App\Exceptions\Apps\AppUnauthenticated;
use App\Exceptions\Auth\HostAccessDenied;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Queries\Apps\AppRolesQuery;

/**
 * Who calls the gateway from a preview or a published app, and the build the host serves them.
 */
final readonly class ResolveAppSession
{
    public function __construct(
        private ResolveHostUser $resolveUser,
        private AppRolesQuery $roles,
        private ResolveExportGrant $resolveExport,
    ) {}

    /**
     * The exporter reading a published deck as the person of its token (ADR 0016).
     */
    public function export(Project $project, string $token): AppContextData
    {
        try {
            [$user, $version] = $this->resolveExport->handle($project, $token);
        } catch (HostSessionInvalid) {
            throw AppUnauthenticated::sessionMissing();
        } catch (HostAccessDenied) {
            throw AppForbidden::noAccess();
        }

        return $this->context(HostKind::App, $project, $user, $version);
    }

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

        return $this->context($host, $project, $user, $version);
    }

    private function context(HostKind $host, Project $project, User $user, ?Version $version): AppContextData
    {
        $manifest = $version?->manifest() ?? AppManifestData::fromArray(null);
        $environment = $host->environment();

        return new AppContextData($project, $user, $environment, $manifest, $version?->id,
            fn (): array => $this->roles->grants($project, $environment, $manifest, $user));
    }
}
