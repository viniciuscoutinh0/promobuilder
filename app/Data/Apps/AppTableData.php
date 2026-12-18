<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Data\AppData\AppTableSchemaData;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Services\AppData\AppTablePolicy;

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
        /** Null for an anonymous visitor: rows they create have no owner. */
        public ?int $userId,
        public AppTableSchemaData $schema,
        public AppTablePolicy $policy,
    ) {}
}
