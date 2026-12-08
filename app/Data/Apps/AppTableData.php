<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Data\AppData\AppTableSchemaData;
use App\Enums\AppEnvironment;
use App\Enums\TableAccess;
use App\Models\Project;

/**
 * A table of an app's database as one user reaches it. Built by AppTableStore, which checks that
 * the table exists.
 */
final readonly class AppTableData
{
    /**
     * @param  bool  $managed  the user holds a role that manages this table: reads and changes every row (ADR 0013)
     */
    public function __construct(
        public Project $project,
        public AppEnvironment $environment,
        public string $name,
        public AppTableRulesData $rules,
        public int $userId,
        public AppTableSchemaData $schema,
        public bool $managed = false,
    ) {}

    public function access(): TableAccess
    {
        return $this->rules->access;
    }

    /**
     * Whether reads and changes are limited to the user's own rows.
     */
    public function onlyOwnRows(): bool
    {
        return $this->access() === TableAccess::PerUser && ! $this->managed;
    }

    /**
     * Columns this user may not write: the managers keep them.
     *
     * @return list<string>
     */
    public function lockedColumns(): array
    {
        return $this->managed ? [] : $this->rules->managerColumns;
    }

    /**
     * Whether the platform keeps who changed each row in updated_by: tables a role manages.
     */
    public function tracksChanges(): bool
    {
        return $this->rules->managedBy !== [];
    }
}
