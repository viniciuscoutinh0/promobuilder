<?php

declare(strict_types=1);

namespace App\Data\AppData;

use App\Enums\MigrationStatementKind;

final readonly class MigrationStatementData
{
    public function __construct(
        public MigrationStatementKind $kind,
        /** Table the statement changes (the index name for DROP INDEX). */
        public string $table,
        public string $sql,
    ) {}
}
