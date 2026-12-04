<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Models\User;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppDatabaseSnapshots;

/**
 * Puts a snapshot back in production. The current state becomes a snapshot first.
 */
final readonly class RestoreAppDatabaseSnapshot
{
    public function __construct(
        private AppDatabase $databases,
        private AppDatabaseSnapshots $snapshots,
        private SnapshotAppDatabase $snapshot,
        private RecordAppDataAudit $audit,
    ) {}

    public function handle(Project $project, User $user, string $name): void
    {
        $source = $this->snapshots->path($project, $name);
        $this->snapshot->handle($project, '-antes-de-restaurar');

        $this->databases->replaceWith($project, AppEnvironment::Production, $source);

        $this->audit->handle($project, $user, AppEnvironment::Production, AppDataAuditAction::Restore, after: ['snapshot' => $name]);
    }
}
