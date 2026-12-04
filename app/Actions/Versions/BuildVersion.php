<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Actions\AppData\PreparePreviewDatabase;
use App\Actions\Autofix\StartAutofix;
use App\Data\Apps\AppManifestData;
use App\Enums\BuildStatus;
use App\Enums\VersionSource;
use App\Events\VersionUpdated;
use App\Exceptions\AppData\InvalidAppManifest;
use App\Exceptions\AppData\InvalidAppSql;
use App\Exceptions\Apps\AppException;
use App\Models\Version;
use App\Services\Builder\BuilderClient;

final readonly class BuildVersion
{
    public function __construct(
        private BuilderClient $builder,
        private StartAutofix $startAutofix,
        private PreparePreviewDatabase $prepareDatabase,
    ) {}

    public function handle(Version $version): Version
    {
        if ($version->build_status->isFinal()) {
            return $version;
        }

        $version->update(['build_status' => BuildStatus::Building]);

        $project = $version->project()->firstOrFail(['id', 'public_id', 'template_version']);
        $result = $this->builder->build($version, $project->public_id, $project->buildRunsChecks());
        $succeeded = $result->succeeded;
        $log = $result->log;
        $appConfig = null;
        $appMigrations = null;

        if ($succeeded) {
            try {
                $manifest = AppManifestData::fromJson($result->appConfig);
                $prepared = $this->prepareDatabase->handle($version->project()->firstOrFail(), $manifest, $result->migrations, $result->queries);
                $appConfig = $prepared->manifest->toArray();
                $appMigrations = $prepared->migrations;
            } catch (InvalidAppManifest $exception) {
                // The gateway enforces this file, so a broken one fails the build like a compile error.
                $succeeded = false;
                $log = trim($log."\n\nInvalid ".AppManifestData::FILE.': '.$exception->getMessage());
            } catch (InvalidAppSql $exception) {
                $succeeded = false;
                $log = trim($log."\n\nDatabase: ".$exception->getMessage());
            } catch (\PDOException|AppException $exception) {
                // Busy or broken preview database: a failed build the person can retry, not a crashed job.
                report($exception);
                $succeeded = false;
                $log = trim($log."\n\nDatabase: the preview database could not be prepared. Try again.");
            }
        }

        $version->update([
            'build_status' => $succeeded ? BuildStatus::Succeeded : BuildStatus::Failed,
            'build_log' => $log === '' ? null : $log,
            'app_config' => $appConfig,
            'app_migrations' => $appMigrations,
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
