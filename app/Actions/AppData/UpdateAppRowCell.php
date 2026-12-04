<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Exceptions\Apps\AppRowNotFound;
use App\Models\Project;
use App\Models\User;
use App\Services\AppData\AppPanelRows;
use App\Services\AppData\AppTableStore;

/**
 * Inline edit of one cell in the Banco panel.
 */
final readonly class UpdateAppRowCell
{
    public function __construct(
        private AppPanelRows $rows,
        private AppTableStore $store,
        private AuditProductionWrite $audited,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Project $project, AppEnvironment $environment, string $table, User $user, int $id, string $column, ?string $value): array
    {
        $appTable = $this->rows->table($project, $environment, $table, $user);
        $values = $this->rows->values($appTable, [$column => $value]);
        $before = $this->store->find($appTable, $id) ?? throw AppRowNotFound::in($table, $id);

        // Only the edited column is kept in the audit.
        return $this->audited->handle($project, $user, $environment, AppDataAuditAction::Update, $table, $id, [$column => $before[$column] ?? null],
            fn (): array => $this->store->update($appTable, $id, $values) ?? throw AppRowNotFound::in($table, $id),
            fn (array $after): array => ['after' => [$column => $after[$column] ?? null]],
        );
    }
}
