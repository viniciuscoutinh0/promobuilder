<?php

declare(strict_types=1);

namespace App\Queries\Admin;

use App\Enums\GrantStatus;
use App\Models\DataGrant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class DataGrantsForAdminQuery
{
    /**
     * @return LengthAwarePaginator<int, DataGrant>
     */
    public function handle(GrantStatus $status): LengthAwarePaginator
    {
        return DataGrant::query()
            ->with(['grantable', 'user:id,name,email'])
            ->where('status', $status->value)
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(25);
    }
}
