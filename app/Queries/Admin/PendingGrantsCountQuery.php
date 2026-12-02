<?php

declare(strict_types=1);

namespace App\Queries\Admin;

use App\Enums\GrantStatus;
use App\Models\ProjectDataGrant;

/**
 * How many data access requests wait for an admin's decision.
 */
final readonly class PendingGrantsCountQuery
{
    public function handle(): int
    {
        return ProjectDataGrant::query()->where('status', GrantStatus::Pending->value)->count();
    }
}
