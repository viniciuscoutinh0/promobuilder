<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
use App\Events\VersionUpdated;
use App\Models\Version;

/**
 * Marks an unfinished build as failed and tells everyone watching the project. A build that
 * already finished keeps its result.
 */
final readonly class FailBuild
{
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

        return true;
    }
}
