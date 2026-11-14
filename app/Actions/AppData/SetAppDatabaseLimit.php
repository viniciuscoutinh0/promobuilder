<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Models\User;

/**
 * Size cap of the project's production database, in MB; null goes back to the platform default.
 */
final readonly class SetAppDatabaseLimit
{
    public function __construct(private RecordAppDataAudit $audit) {}

    public function handle(Project $project, User $admin, ?int $megabytes): void
    {
        $before = $project->app_db_max_mb;
        $project->update(['app_db_max_mb' => $megabytes]);

        $this->audit->handle($project, $admin, AppEnvironment::Production, AppDataAuditAction::Limit,
            before: ['max_mb' => $before], after: ['max_mb' => $megabytes]);
    }
}
