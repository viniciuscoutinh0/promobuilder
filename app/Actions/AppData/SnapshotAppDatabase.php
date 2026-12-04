<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppDatabaseSnapshots;

final readonly class SnapshotAppDatabase
{
    public function __construct(
        private AppDatabase $databases,
        private AppDatabaseSnapshots $snapshots,
    ) {}

    public function handle(Project $project, bool $beforeRestore = false): ?string
    {
        if (! $this->databases->exists($project, AppEnvironment::Production)) {
            return null;
        }

        $name = AppDatabaseSnapshots::name(now()->toImmutable(), $beforeRestore);
        $this->databases->copyTo($project, AppEnvironment::Production, $this->snapshots->directory($project).'/'.$name);

        return $name;
    }
}
