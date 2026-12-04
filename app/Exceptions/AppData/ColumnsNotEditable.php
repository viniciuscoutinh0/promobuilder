<?php

declare(strict_types=1);

namespace App\Exceptions\AppData;

/**
 * The "Banco" panel sent a column it does not edit: a platform column or one the table lacks.
 */
final class ColumnsNotEditable extends AppDataException
{
    /**
     * @param  list<string>  $columns
     */
    public static function named(array $columns): self
    {
        return new self('Columns not editable here: '.implode(', ', $columns).'.');
    }
}
