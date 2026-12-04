<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Statements an app migration may contain (docs/design.md, "Dados próprios").
 */
enum MigrationStatementKind
{
    case CreateTable;
    case AddColumn;
    case DropColumn;
    case DropTable;
    case CreateIndex;
    case DropIndex;
    case Insert;

    /**
     * Removes data the previous version of the app may still read: publishing asks first.
     */
    public function isDestructive(): bool
    {
        return $this === self::DropColumn || $this === self::DropTable;
    }
}
