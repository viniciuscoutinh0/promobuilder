<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\AppData\SnapshotAppDatabase;
use App\Models\Project;
use App\Services\AppData\AppDatabaseSnapshots;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

final class SnapshotAppDatabases extends Command
{
    /** @var string */
    protected $signature = 'promobuilder:snapshot-app-databases';

    /** @var string */
    protected $description = 'Snapshot every production app database and drop snapshots past the retention';

    public function handle(SnapshotAppDatabase $snapshot, AppDatabaseSnapshots $snapshots): int
    {
        $taken = 0;
        $keepAfter = now()->subDays((int) config('promobuilder.app_databases.backup_days'));

        foreach (Project::query()->select(['id', 'public_id', 'app_db_max_mb'])->lazyById() as $project) {
            try {
                $taken += $snapshot->handle($project) === null ? 0 : 1;
            } catch (\Throwable $exception) {
                // One broken database must not stop the backups of the others.
                report($exception);
            }

            $directory = $snapshots->directory($project);

            foreach (File::isDirectory($directory) ? File::files($directory) : [] as $file) {
                $takenAt = AppDatabaseSnapshots::takenAt($file->getFilename());

                if ($takenAt !== null && $takenAt->lessThan($keepAfter)) {
                    File::delete($file->getPathname());
                }
            }
        }

        $this->components->info("Took {$taken} snapshots.");

        return self::SUCCESS;
    }
}
