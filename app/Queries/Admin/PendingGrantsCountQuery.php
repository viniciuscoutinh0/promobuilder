<?php

declare(strict_types=1);

namespace App\Queries\Admin;

use App\Models\DataGrant;

final readonly class PendingGrantsCountQuery
{
    public function handle(): int
    {
        return DataGrant::query()->awaitingDecision()->count();
    }
}
