<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Data\Apps\AppTableData;
use App\Exceptions\AppData\ColumnsNotEditable;

/**
 * What the "Banco" panel may write into a row.
 */
final readonly class AppPanelRows
{
    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function values(AppTableData $table, array $values): array
    {
        $editable = AppSchemaRules::editableColumns($table->schema->columnNames());
        $unknown = array_diff(array_keys($values), $editable);

        if ($unknown !== []) {
            throw ColumnsNotEditable::named(array_values($unknown));
        }

        return array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $values);
    }
}
