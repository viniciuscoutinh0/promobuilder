<?php

declare(strict_types=1);

namespace App\Exceptions\Files;

/**
 * import_spreadsheet was called with arguments it cannot use; the message goes back to the agent.
 */
final class InvalidSpreadsheetImport extends FilesException
{
    public static function badTable(string $table): self
    {
        return new self("{$table} is not a valid table name (lowercase letters, digits and _).");
    }

    public static function badMapping(string $column): self
    {
        return new self("map each header to a valid column name other than id, owner_id, created_at and updated_at (got \"{$column}\").");
    }

    public static function emptyMapping(): self
    {
        return new self('map at least one sheet header to a table column.');
    }
}
