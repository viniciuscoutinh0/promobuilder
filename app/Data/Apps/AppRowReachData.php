<?php

declare(strict_types=1);

namespace App\Data\Apps;

/**
 * Other people's rows a person reaches through managedBy or viewedBy (ADR 0013): every row, or the
 * rows matching any of the conditions (column => value, all of them).
 */
final readonly class AppRowReachData
{
    /**
     * @param  list<array<string, string>>  $conditions
     */
    public function __construct(
        public bool $everyRow = false,
        public array $conditions = [],
    ) {}
}
