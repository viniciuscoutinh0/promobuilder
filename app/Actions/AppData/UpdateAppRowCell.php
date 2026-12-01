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
use Illuminate\Support\Facades\DB;

/**
 * Inline edit of one cell in the Banco panel.
 */
final readonly class UpdateAppRowCell
{
    public function __construct(
        private AppPanelRows $rows,
        private AppTableStore $store,
        private RecordAppDataAudit $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Project $project, AppEnvironment $environment, string $table, User $user, int $id, string $column, ?string $value): array
    {
        $appTable = $this->rows->table($project, $environment, $table, $user);
        $values = $this->rows->values($appTable, [$column => $value]);
        $before = $this->store->find($appTable, $id) ?? throw AppRowNotFound::in($table, $id);

        if ($environment !== AppEnvironment::Production) {
            return $this->store->update($appTable, $id, $values) ?? throw AppRowNotFound::in($table, $id);
        }

        // The audit row is written first, in a transaction the app write must finish inside:
        // a production edit never lands without its record. Only the edited column is kept.
        return DB::transaction(function () use ($project, $user, $environment, $table, $id, $column, $before, $appTable, $values): array {
            $audit = $this->audit->handle($project, $user, $environment, AppDataAuditAction::Update, $table, $id, [$column => $before[$column] ?? null]);
            $after = $this->store->update($appTable, $id, $values) ?? throw AppRowNotFound::in($table, $id);
            $audit->update(['after' => [$column => $after[$column] ?? null]]);

            return $after;
        });
    }
}
