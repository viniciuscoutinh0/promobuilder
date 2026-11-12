<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Actions\Autofix\StartAutofix;
use App\Enums\BuildStatus;
use App\Enums\VersionSource;
use App\Events\VersionUpdated;
use App\Exceptions\Apps\InvalidAppManifest;
use App\Models\Version;
use App\Services\Apps\AppManifest;
use App\Services\Builder\BuilderClient;

final readonly class BuildVersion
{
    public function __construct(
        private BuilderClient $builder,
        private StartAutofix $startAutofix,
    ) {}

    public function handle(Version $version): Version
    {
        if ($version->build_status->isFinal()) {
            return $version;
        }

        $version->update(['build_status' => BuildStatus::Building]);

        $result = $this->builder->build($version, $version->project()->value('public_id'));
        $succeeded = $result->succeeded;
        $log = $result->log;
        $appConfig = null;

        if ($succeeded) {
            try {
                $appConfig = AppManifest::fromJson($result->appConfig)->toArray();
            } catch (InvalidAppManifest $exception) {
                // The gateway enforces this file, so a broken one fails the build like a compile error.
                $succeeded = false;
                $log = trim($log."\n\nInvalid ".AppManifest::FILE.': '.$exception->getMessage());
            }
        }

        $version->update([
            'build_status' => $succeeded ? BuildStatus::Succeeded : BuildStatus::Failed,
            'build_log' => $log === '' ? null : $log,
            'app_config' => $appConfig,
            'built_at' => now(),
        ]);

        // Best effort: a WebSocket outage must not turn a finished build into a retried job.
        rescue(fn () => VersionUpdated::dispatch($version->project_id, $version->id, $version->number, $version->build_status));

        // Builds broken by the agent are repaired by the agent; people decide for their own edits.
        if (! $succeeded && in_array($version->source, [VersionSource::Chat, VersionSource::Autofix], true)) {
            rescue(fn () => $this->startAutofix->handle($version));
        }

        return $version;
    }
}
