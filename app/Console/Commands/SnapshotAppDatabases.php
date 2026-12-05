<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\AppData\PruneAppDatabaseSnapshots;
use App\Actions\AppData\SnapshotAppDatabase;
use App\Models\Project;
use Illuminate\Console\Command;

final class SnapshotAppDatabases extends Command
{
    protected $signature = 'promobuilder:snapshot-app-databases';

    protected $description = 'Snapshot every production app database and drop snapshots past the retention';

    public function handle(SnapshotAppDatabase $snapshot, PruneAppDatabaseSnapshots $prune): int
    {
        $taken = 0;

        foreach (Project::query()->select(['id', 'public_id', 'app_db_max_mb'])->lazyById() as $project) {
            try {
                $taken += $snapshot->handle($project) === null ? 0 : 1;
            } catch (\Throwable $exception) {
                // One broken database must not stop the backups of the others.
                report($exception);
            }

            $prune->handle($project);
        }

        $this->components->info("Took {$taken} snapshots.");

        return self::SUCCESS;
    }
}
