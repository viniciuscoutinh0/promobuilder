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
     * @param  bool  $managed  the user holds a role that manages this per-user table: reads and changes every row (ADR 0013)
     * @param  list<string>  $lockedColumns  columns this user may not write, kept for the managers
     */
    public function __construct(
        public Project $project,
        public AppEnvironment $environment,
        public string $name,
        public TableAccess $access,
        public int $userId,
        public AppTableSchemaData $schema,
        public bool $managed = false,
        public array $lockedColumns = [],
    ) {}

    /**
     * Whether reads and changes are limited to the user's own rows.
     */
    public function onlyOwnRows(): bool
    {
        return $this->access === TableAccess::PerUser && ! $this->managed;
    }
}
