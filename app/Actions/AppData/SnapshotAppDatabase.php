<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppDatabaseSnapshots;

/**
 * Consistent copy of the production database next to the others of the project.
 */
final readonly class SnapshotAppDatabase
{
    public function __construct(
        private AppDatabase $databases,
        private AppDatabaseSnapshots $snapshots,
    ) {}

    /**
     * @return string|null The snapshot's name; null when the project has no production database.
     */
    public function handle(Project $project, string $suffix = ''): ?string
    {
        if (! $this->databases->exists($project, AppEnvironment::Production)) {
            return null;
        }

        $name = now()->format('Y-m-d_His').$suffix.'.sqlite';
        $this->databases->copyTo($project, AppEnvironment::Production, $this->snapshots->directory($project).'/'.$name);

        return $name;
    }
}
