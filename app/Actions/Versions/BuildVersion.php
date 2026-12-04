<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Actions\AppData\PreparePreviewDatabase;
use App\Actions\Autofix\StartAutofix;
use App\Data\Apps\AppManifestData;
use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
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

        $project = $version->project()->firstOrFail();
        $result = $this->builder->build($project, $version);
        $failure = $result->failure;
        $log = $result->log;
        $appConfig = null;
        $appMigrations = null;

        if ($failure === null) {
            try {
                $manifest = AppManifestData::fromJson($result->appConfig);
                $prepared = $this->prepareDatabase->handle($project, $manifest, $result->migrations, $result->queries);
                $appConfig = $prepared->manifest->toArray();
                $appMigrations = $prepared->migrations;
            } catch (InvalidAppManifest $exception) {
                // The gateway enforces this file, so a broken one fails the build like a compile error.
                $failure = BuildFailure::Code;
                $log = trim($log."\n\nInvalid ".AppManifestData::FILE.': '.$exception->getMessage());
            } catch (InvalidAppSql $exception) {
                $failure = BuildFailure::Code;
                $log = trim($log."\n\nDatabase: ".$exception->getMessage());
            } catch (\PDOException|AppException $exception) {
                // Busy or broken preview database: a failed build the person can retry, not a crashed job.
                report($exception);
                $failure = BuildFailure::Internal;
                $log = trim($log."\n\nDatabase: the preview database could not be prepared. Try again.");
            }
        }

        $version->update([
            'build_status' => $failure === null ? BuildStatus::Succeeded : BuildStatus::Failed,
            'build_log' => $log === '' ? null : $log,
            'build_failure' => $failure,
            'app_config' => $appConfig,
            'app_migrations' => $appMigrations,
            'built_at' => now(),
        ]);

        // Best effort: a WebSocket outage must not turn a finished build into a retried job.
        rescue(fn () => VersionUpdated::dispatch($version->project_id, $version->id, $version->number, $version->build_status));

        // Builds broken by the agent are repaired by the agent; people decide for their own edits.
        if ($failure !== null && $version->source->isByAgent()) {
            rescue(fn () => $this->startAutofix->handle($version));
        }

        return $version;
    }
}
