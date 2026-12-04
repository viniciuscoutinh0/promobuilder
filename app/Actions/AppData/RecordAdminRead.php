<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Models\User;

/**
 * Admins see production data without answering for it (they are not its owner): each look, copy
 * or export is recorded. Views are kept to one record per admin and table every 10 minutes, since
 * every page, filter and sort of the Banco panel is a read.
 */
final readonly class RecordAdminRead
{
    private const int VIEW_WINDOW_MINUTES = 10;

    public function __construct(private RecordAppDataAudit $audit) {}

    public function handle(Project $project, User $user, AppEnvironment $environment, AppDataAuditAction $action, ?string $table = null): void
    {
        if ($environment !== AppEnvironment::Production || ! $user->is_admin || $user->can('editAppData', [$project, $environment])) {
            return;
        }

        if ($action === AppDataAuditAction::View && $this->viewedRecently($project, $user, $table)) {
            return;
        }

        $this->audit->handle($project, $user, $environment, $action, $table);
    }

    private function viewedRecently(Project $project, User $user, ?string $table): bool
    {
        return $project->appDataAudits()
            ->where('user_id', $user->id)
            ->where('action', AppDataAuditAction::View->value)
            ->where('table_name', $table)
            ->where('created_at', '>=', now()->subMinutes(self::VIEW_WINDOW_MINUTES))
            ->exists();
    }
}
