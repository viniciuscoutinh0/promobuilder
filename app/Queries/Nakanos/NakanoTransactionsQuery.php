<?php

declare(strict_types=1);

namespace App\Queries\Nakanos;

use App\Models\NakanoTransaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * The movements of nakanos, newest first: everyone's, or one person's.
 */
final readonly class NakanoTransactionsQuery
{
    private const int PER_PAGE = 25;

    /**
     * @return LengthAwarePaginator<int, NakanoTransaction>
     */
    public function handle(?int $userId = null): LengthAwarePaginator
    {
        return NakanoTransaction::query()
            ->with(['user:id,name', 'creator:id,name', 'message:id,project_id', 'message.project:id,name'])
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }
}
