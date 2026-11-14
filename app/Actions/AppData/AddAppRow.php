<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Models\User;
use App\Services\AppData\AppPanelRows;
use App\Services\AppData\AppTableStore;
use Illuminate\Support\Facades\DB;

/**
 * "Adicionar linha" in the Banco panel. The row belongs to the person adding it.
 */
final readonly class AddAppRow
{
    public function __construct(
        private AppPanelRows $rows,
        private AppTableStore $store,
        private RecordAppDataAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $values  column => text from the form
     * @return array<string, mixed>
     */
    public function handle(Project $project, AppEnvironment $environment, string $table, User $user, array $values): array
    {
        $appTable = $this->rows->table($project, $environment, $table, $user);
        $values = $this->rows->values($appTable, $values);

        if ($environment !== AppEnvironment::Production) {
            return $this->store->insert($appTable, $values);
        }

        // Audit first, inside the transaction the app write finishes in (see UpdateAppRowCell).
        return DB::transaction(function () use ($project, $user, $environment, $table, $appTable, $values): array {
            $audit = $this->audit->handle($project, $user, $environment, AppDataAuditAction::Insert, $table);
            $row = $this->store->insert($appTable, $values);
            $audit->update(['row_id' => (int) $row['id'], 'after' => $row]);

            return $row;
        });
    }
}
