<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Actions\AppData\PreparePreviewDatabase;
use App\Actions\Autofix\StartAutofix;
use App\Data\Apps\AppManifestData;
use App\Data\Emails\EmailTemplateData;
use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
use App\Events\VersionUpdated;
use App\Exceptions\AppData\InvalidAppManifest;
use App\Exceptions\AppData\InvalidAppSql;
use App\Exceptions\Apps\AppException;
use App\Exceptions\Emails\InvalidEmailTemplate;
use App\Exceptions\HouseData\DataSourceNotApproved;
use App\Jobs\CaptureProjectThumbnailJob;
use App\Models\Version;
use App\Services\Builder\BuilderClient;
use App\Services\Builder\BuilderContract;
use App\Services\Emails\EmailTemplateCompiler;

final readonly class BuildVersion
{
    public function __construct(
        private BuilderClient $builder,
        private StartAutofix $startAutofix,
        private PreparePreviewDatabase $prepareDatabase,
        private FailBuild $failBuild,
        private EmailTemplateCompiler $emails,
        private CheckDataSources $checkDataSources,
    ) {}

    public function handle(Version $version): Version
    {
        if ($version->build_status->isFinal()) {
            return $version;
        }

        $version->update(['build_status' => BuildStatus::Building]);
        VersionUpdated::send($version);

        $project = $version->project()->firstOrFail();
        $result = $this->builder->build($project, $version);
        $failure = $result->failure;
        $log = $result->log;
        $appConfig = null;
        $appMigrations = null;
        $emailTemplates = null;

        if ($failure === null) {
            try {
                if ($project->kind->checksDataSourcesOnBuild()) {
                    $this->checkDataSources->handle($project, $result->dataSources);
                }
                // Before the database: a refused template leaves the preview schema as it was.
                $emailTemplates = array_map(fn (EmailTemplateData $template): array => $template->toStored(), $this->emails->compile($result->emails));
                $manifest = AppManifestData::fromJson($result->appConfig)->checkedFor($project->kind);
                $prepared = $this->prepareDatabase->handle($project, $manifest, $result->migrations, $result->queries);
                $appConfig = $prepared->manifest->toArray();
                $appMigrations = $prepared->migrations;
            } catch (DataSourceNotApproved $exception) {
                $failure = BuildFailure::Code;
                $log = trim($log."\n\nCompany data: ".$exception->getMessage());
            } catch (InvalidEmailTemplate $exception) {
                $failure = BuildFailure::Code;
                $log = trim($log."\n\nInvalid email template ".$exception->getMessage());
            } catch (InvalidAppManifest $exception) {
                // The gateway enforces this file, so a broken one fails the build like a compile error.
                $failure = BuildFailure::Code;
                $log = trim($log."\n\nInvalid ".BuilderContract::appConfigFile().': '.$exception->getMessage());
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

        if ($failure !== null) {
            // Builds broken by the agent are repaired by the agent; people decide for their own edits.
            if ($this->failBuild->handle($version, $failure, $log) && $version->source->isByAgent()) {
                rescue(fn () => $this->startAutofix->handle($version));
            }

            return $version;
        }

        $version->update([
            'build_status' => BuildStatus::Succeeded,
            'build_log' => $log === '' ? null : $log,
            'build_failure' => null,
            'app_config' => $appConfig,
            'app_migrations' => $appMigrations,
            'email_templates' => $emailTemplates === [] ? null : $emailTemplates,
            'built_at' => now(),
        ]);

        VersionUpdated::send($version);
        CaptureProjectThumbnailJob::dispatch($version->id);

        return $version;
    }
}
