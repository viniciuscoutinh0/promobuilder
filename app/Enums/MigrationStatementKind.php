<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Statements an app migration may contain (docs/design.md, "Dados próprios").
 */
enum MigrationStatementKind: string
{
    case CreateTable = 'create_table';
    case AddColumn = 'add_column';
    case DropColumn = 'drop_column';
    case DropTable = 'drop_table';
    case CreateIndex = 'create_index';
    case DropIndex = 'drop_index';
    case Insert = 'insert';

    /**
     * Removes data the previous version of the app may still read: publishing asks first.
     */
    public function isDestructive(): bool
    {
        return $this === self::DropColumn || $this === self::DropTable;
    }
}
