<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
use App\Events\VersionUpdated;
use App\Models\Version;
use App\Services\Files\ProjectThumbnails;

/**
 * Marks an unfinished build as failed and tells everyone watching the project. A build that
 * already finished keeps its result. The newest version failing takes the photo off its project's card.
 */
final readonly class FailBuild
{
    public function __construct(private ProjectThumbnails $thumbnails) {}

    /**
     * @return bool Whether the build was failed.
     */
    public function handle(Version $version, BuildFailure $failure, ?string $log): bool
    {
        $failed = Version::query()
            ->whereKey($version->id)
            ->whereIn('build_status', BuildStatus::unfinishedValues())
            ->update([
                'build_status' => BuildStatus::Failed->value,
                'build_log' => $log === '' ? null : $log,
                'build_failure' => $failure->value,
                'built_at' => now(),
            ]);

        if ($failed === 0) {
            return false;
        }

        $version->refresh();
        VersionUpdated::send($version);

        // The newest version failed: its card goes back to the project's initial (docs/design.md).
        if (Version::query()->newerThan($version)->doesntExist()) {
            $this->thumbnails->forget($version->project()->firstOrFail());
        }

        return true;
    }
}
