<?php

declare(strict_types=1);

namespace App\Queries\Admin;

use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

final readonly class UsersForAdminQuery
{
    private const int PER_PAGE = 25;

    /**
     * Users with their groups and today's token usage (as tokens_today).
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function handle(string $search = ''): LengthAwarePaginator
    {
        $term = '%'.Str::lower(trim($search)).'%';

        return User::query()
            ->with('groups')
            ->addSelect([
                'tokens_today' => TokenUsage::query()
                    ->selectRaw('input_tokens + output_tokens')
                    ->whereColumn('token_usages.user_id', 'users.id')
                    ->whereDate('date', now()->toDateString())
                    ->limit(1),
            ])
            ->when(trim($search) !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(name) like ?', [$term])
                ->orWhereRaw('lower(email) like ?', [$term])))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);
    }
}
