<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Data\Apps\AppTableData;
use App\Enums\AppEnvironment;
use App\Enums\TableAccess;
use App\Models\Project;
use App\Models\User;
use InvalidArgumentException;

/**
 * Turns what the "Banco" panel sends (text from inputs) into rows the table store accepts: only the
 * table's own columns, empty text as NULL. The panel sees every user's rows, so it works as "shared".
 */
final readonly class AppPanelRows
{
    public function __construct(private AppTableStore $store) {}

    public function table(Project $project, AppEnvironment $environment, string $table, User $user): AppTableData
    {
        $appTable = new AppTableData($project, $environment, $table, TableAccess::Shared, $user->id);
        $this->store->schemaOf($appTable);

        return $appTable;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function values(AppTableData $table, array $values): array
    {
        $editable = array_diff($this->store->schemaOf($table)->columnNames(), array_keys(AppSchema::SYSTEM_COLUMNS));
        $unknown = array_diff(array_keys($values), $editable);

        if ($unknown !== []) {
            throw new InvalidArgumentException('Columns not editable here: '.implode(', ', $unknown).'.');
        }

        return array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $values);
    }
}
