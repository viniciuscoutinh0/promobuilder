<?php

declare(strict_types=1);

namespace App\Data\Apps;

/**
 * Which rows of a table one person manages (ADR 0013): every row, the rows matching any of the
 * conditions (column => value, all of them), or none.
 */
final readonly class AppRowManagementData
{
    /**
     * @param  list<array<string, string>>  $conditions
     */
    public function __construct(
        public bool $everyRow = false,
        public array $conditions = [],
    ) {}

    public function managesSomeRows(): bool
    {
        return $this->everyRow || $this->conditions !== [];
    }
}
