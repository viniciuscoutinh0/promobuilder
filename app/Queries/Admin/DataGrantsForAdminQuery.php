<?php

declare(strict_types=1);

namespace App\Queries\Admin;

use App\Enums\GrantStatus;
use App\Models\DataGrant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final readonly class DataGrantsForAdminQuery
{
    /**
     * @return LengthAwarePaginator<int, DataGrant>
     */
    public function handle(GrantStatus $status): LengthAwarePaginator
    {
        return DataGrant::query()
            ->with(['grantable', 'user:id,name,email'])
            ->when($status === GrantStatus::Pending, fn (Builder $query) => $query->awaitingDecision(), fn (Builder $query) => $query->where('status', $status->value))
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(25);
    }
}
