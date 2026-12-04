<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Models\Project;
use App\Queries\AppData\AppDatabaseSnapshotsQuery;
use App\Services\AppData\AppDatabaseSnapshots;
use Illuminate\Support\Facades\File;

/**
 * Drops the project's snapshots taken more than backup_days ago.
 */
final readonly class PruneAppDatabaseSnapshots
{
    public function __construct(
        private AppDatabaseSnapshotsQuery $list,
        private AppDatabaseSnapshots $snapshots,
    ) {}

    /**
     * @return int How many were dropped.
     */
    public function handle(Project $project): int
    {
        $keepAfter = now()->subDays((int) config('promobuilder.app_databases.backup_days'));
        $dropped = 0;

        foreach ($this->list->handle($project) as $snapshot) {
            if ($snapshot['takenAt']?->lessThan($keepAfter)) {
                File::delete($this->snapshots->path($project, $snapshot['name']));
                $dropped++;
            }
        }

        return $dropped;
    }
}
