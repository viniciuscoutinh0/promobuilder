<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Models\User;
use App\Services\AppData\AppPanelRows;
use App\Services\AppData\AppTableStore;

/**
 * "Excluir selecionadas" in the Banco panel. Ids that no longer exist are skipped.
 */
final readonly class DeleteAppRows
{
    public const int MAX_ROWS = 100;

    public function __construct(
        private AppPanelRows $rows,
        private AppTableStore $store,
        private AuditProductionWrite $audited,
    ) {}

    /**
     * @param  list<int>  $ids
     * @return int Rows deleted.
     */
    public function handle(Project $project, AppEnvironment $environment, string $table, User $user, array $ids): int
    {
        $appTable = $this->rows->table($project, $environment, $table, $user);
        $deleted = 0;

        foreach (array_slice(array_values(array_unique($ids)), 0, self::MAX_ROWS) as $id) {
            $before = $this->store->find($appTable, $id);

            if ($before === null) {
                continue;
            }

            // In production the deleted row is kept in the audit (to put it back by hand if needed).
            // Deleted meanwhile by someone else: no audit row for a delete that did not happen.
            $removed = $this->audited->handle($project, $user, $environment, AppDataAuditAction::Delete, $table, $id, $before,
                fn (): bool => $this->store->delete($appTable, $id),
                fn (bool $removed): ?array => $removed ? [] : null,
            );

            $deleted += $removed ? 1 : 0;
        }

        return $deleted;
    }
}
