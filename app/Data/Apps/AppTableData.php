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
    public function __construct(
        public Project $project,
        public AppEnvironment $environment,
        public string $name,
        public AppTableRulesData $rules,
        public int $userId,
        public AppTableSchemaData $schema,
        /** The rows this user manages: read and change them as well as their own (ADR 0013). */
        public AppRowManagementData $management = new AppRowManagementData,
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
        return $this->access() === TableAccess::PerUser && ! $this->management->everyRow;
    }

    /**
     * Columns this user may not write on rows they do not manage: the managers keep them.
     *
     * @return list<string>
     */
    public function lockedColumns(): array
    {
        return $this->management->everyRow ? [] : $this->rules->managerColumns;
    }

    /**
     * Whether the platform keeps who changed each row in updated_by: tables a role manages.
     */
    public function tracksChanges(): bool
    {
        return $this->rules->managedBy !== [];
    }
}
