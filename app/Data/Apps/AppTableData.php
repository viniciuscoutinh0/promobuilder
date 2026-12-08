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
     * Columns this user may not set when filing a row: the manager columns, unless they manage every row.
     *
     * @return list<string>
     */
    public function lockedOnCreate(): array
    {
        return $this->management->everyRow ? [] : $this->rules->managerColumns;
    }

    /**
     * Columns this user may not change on an existing row: the manager columns of rows they do not
     * manage, and the matched columns unless they manage every row.
     *
     * @return list<string>
     */
    public function lockedOnUpdate(bool $managesRow): array
    {
        if ($this->management->everyRow) {
            return [];
        }

        return array_values(array_unique([...($managesRow ? [] : $this->rules->managerColumns), ...$this->rules->matchedColumns()]));
    }

    /**
     * Whether deletes are limited to the user's own rows: always in per-user tables (managing is never
     * deleting someone else's), and in managed shared tables unless the user manages every row, so
     * nobody erases a decision they could not make.
     */
    public function deletesOnlyOwnRows(): bool
    {
        return $this->access() === TableAccess::PerUser || ($this->tracksChanges() && ! $this->management->everyRow);
    }

    /**
     * Whether the platform keeps who changed each row in updated_by: tables a role manages.
     */
    public function tracksChanges(): bool
    {
        return $this->rules->managedBy !== [];
    }
}
