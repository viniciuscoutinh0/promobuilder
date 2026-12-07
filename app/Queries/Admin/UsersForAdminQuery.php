<?php

declare(strict_types=1);

namespace App\Queries\Admin;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

final readonly class UsersForAdminQuery
{
    private const int PER_PAGE = 25;

    /**
     * Users with their groups.
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function handle(string $search = ''): LengthAwarePaginator
    {
        $term = '%'.Str::lower(trim($search)).'%';

        return User::query()
            ->with('groups')
            ->when(trim($search) !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(name) like ?', [$term])
                ->orWhereRaw('lower(email) like ?', [$term])))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);
    }
}
