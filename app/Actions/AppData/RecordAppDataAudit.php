<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\AppDataAudit;
use App\Models\Project;
use App\Models\User;

final readonly class RecordAppDataAudit
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function handle(
        Project $project,
        User $user,
        AppEnvironment $environment,
        AppDataAuditAction $action,
        ?string $table = null,
        ?int $rowId = null,
        ?array $before = null,
        ?array $after = null,
    ): AppDataAudit {
        return AppDataAudit::query()->create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'environment' => $environment,
            'action' => $action,
            'table_name' => $table,
            'row_id' => $rowId,
            'before' => $before,
            'after' => $after,
        ]);
    }
}
