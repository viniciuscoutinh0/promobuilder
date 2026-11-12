<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Actions\Autofix\StartAutofix;
use App\Enums\BuildStatus;
use App\Enums\VersionSource;
use App\Events\VersionUpdated;
use App\Models\Version;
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

        $version->update([
            'build_status' => $result->succeeded ? BuildStatus::Succeeded : BuildStatus::Failed,
            'build_log' => $result->log === '' ? null : $result->log,
            'built_at' => now(),
        ]);

        // Best effort: a WebSocket outage must not turn a finished build into a retried job.
        rescue(fn () => VersionUpdated::dispatch($version->project_id, $version->id, $version->number, $version->build_status));

        // Builds broken by the agent are repaired by the agent; people decide for their own edits.
        if (! $result->succeeded && in_array($version->source, [VersionSource::Chat, VersionSource::Autofix], true)) {
            rescue(fn () => $this->startAutofix->handle($version));
        }

        return $version;
    }
}
