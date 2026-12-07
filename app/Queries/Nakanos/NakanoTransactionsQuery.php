<?php

declare(strict_types=1);

namespace App\Queries\Nakanos;

use App\Models\NakanoTransaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The movements of nakanos, newest first, with the person, the admin and the answer's project.
 */
final readonly class NakanoTransactionsQuery
{
    private const int PER_PAGE = 25;

    /**
     * @return LengthAwarePaginator<int, NakanoTransaction>
     */
    public function handle(?int $userId = null): LengthAwarePaginator
    {
        return $this->query($userId)->paginate(self::PER_PAGE);
    }

    /**
     * @return Collection<int, NakanoTransaction>
     */
    public function latest(int $userId, int $limit): Collection
    {
        return $this->query($userId)->limit($limit)->get()->toBase();
    }

    /**
     * @return Builder<NakanoTransaction>
     */
    private function query(?int $userId): Builder
    {
        return NakanoTransaction::query()
            ->with(['user:id,name', 'creator:id,name', 'message:id,project_id', 'message.project:id,name'])
            ->when($userId !== null, fn (Builder $query) => $query->where('user_id', $userId))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
