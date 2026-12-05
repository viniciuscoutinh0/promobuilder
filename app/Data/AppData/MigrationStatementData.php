<?php

declare(strict_types=1);

namespace App\Data\AppData;

use App\Enums\MigrationStatementKind;

final readonly class MigrationStatementData
{
    public function __construct(
        public MigrationStatementKind $kind,
        public string $sql,
    ) {}
}
