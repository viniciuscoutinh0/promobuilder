<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Enums\TableAccess;

/**
 * How a table of app.config.json is reached: its access, the roles that manage it and the columns
 * only they write (ADR 0013). Managing a per-user table also means reading and changing every row;
 * a shared table already lets everyone do that, so there it only reserves columns.
 */
final readonly class AppTableRulesData
{
    /**
     * @param  list<string>  $managedBy
     * @param  list<string>  $managerColumns
     */
    public function __construct(
        public TableAccess $access,
        public array $managedBy = [],
        public array $managerColumns = [],
    ) {}

    /**
     * Whether someone holding these roles manages the table.
     *
     * @param  list<string>  $roles
     */
    public function isManagedBy(array $roles): bool
    {
        return array_intersect($this->managedBy, $roles) !== [];
    }

    /**
     * @return array{access: string, managedBy?: list<string>, managerColumns?: list<string>}
     */
    public function toArray(): array
    {
        return array_filter(
            ['access' => $this->access->value, 'managedBy' => $this->managedBy, 'managerColumns' => $this->managerColumns],
            fn (string|array $value): bool => $value !== [],
        );
    }
}
