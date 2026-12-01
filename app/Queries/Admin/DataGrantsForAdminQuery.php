<?php

declare(strict_types=1);

namespace App\Queries\Admin;

use App\Enums\GrantStatus;
use App\Models\ProjectDataGrant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class DataGrantsForAdminQuery
{
    /**
     * @return LengthAwarePaginator<int, ProjectDataGrant>
     */
    public function handle(GrantStatus $status): LengthAwarePaginator
    {
        return ProjectDataGrant::query()
            ->with(['grantable', 'project:id,name,slug', 'requester:id,name'])
            ->where('status', $status->value)
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(25);
    }
}
