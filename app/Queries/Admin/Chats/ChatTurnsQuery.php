<?php

declare(strict_types=1);

namespace App\Queries\Admin\Chats;

use App\Data\Admin\ChatTurnFiltersData;
use App\Enums\TurnSort;
use App\Models\Message;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * The page of turns the admin's chat analysis lists.
 */
final readonly class ChatTurnsQuery
{
    public function __construct(private ChatTurns $turns) {}

    /**
     * @return LengthAwarePaginator<int, Message>
     */
    public function handle(ChatTurnFiltersData $filters, int $perPage = 25): LengthAwarePaginator
    {
        $query = $this->turns->selectRow($this->turns->filtered($filters));

        if ($filters->sort === TurnSort::Cost) {
            // Unpriced answers last on both drivers: SQL Server sorts nulls first.
            $query->orderByRaw('CASE WHEN ('.ChatTurns::COST_SQL.') IS NULL THEN 1 ELSE 0 END')
                ->orderByRaw('('.ChatTurns::COST_SQL.') DESC');
        }

        return $query->orderByDesc('answers.id')->paginate($perPage);
    }
}
