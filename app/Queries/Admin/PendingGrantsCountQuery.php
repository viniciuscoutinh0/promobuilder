<?php

declare(strict_types=1);

namespace App\Queries\Admin;

use App\Enums\GrantStatus;
use App\Models\DataGrant;

final readonly class PendingGrantsCountQuery
{
    public function handle(): int
    {
        return DataGrant::query()->where('status', GrantStatus::Pending->value)->count();
    }
}
