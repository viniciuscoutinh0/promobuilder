<?php

declare(strict_types=1);

namespace App\Queries\Admin\Chats;

use App\Data\Admin\ChatProjectData;
use App\Data\Admin\ChatTurnFiltersData;
use App\Enums\MessageStatus;
use App\Enums\TurnSort;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The projects with turns the filters keep, each with their sums: the list the admin picks a chat
 * from. The project filter is left out, so every project stays in the list while one is open.
 */
final readonly class ChatProjectsQuery
{
    public function __construct(private ChatTurns $turns) {}

    /**
     * @return Collection<int, ChatProjectData>
     */
    public function handle(ChatTurnFiltersData $filters): Collection
    {
        $cost = ChatTurns::COST_SQL;
        $query = $this->turns->filtered(new ChatTurnFiltersData(...[...get_object_vars($filters), 'projectId' => null]))->toBase()
            ->groupBy('answers.project_id', 'projects.name')
            ->select('answers.project_id', 'projects.name')
            ->selectRaw('count(*) as turns')
            ->selectRaw('sum(CASE WHEN answers.status = ? THEN 1 ELSE 0 END) as failed', [MessageStatus::Failed->value])
            // Token sums go past an int over months of answers on SQL Server.
            ->selectRaw('sum(CAST(answers.input_tokens AS BIGINT) + CAST(answers.output_tokens AS BIGINT)) as tokens')
            ->selectRaw("sum({$cost}) as cost")
            ->selectRaw('sum(COALESCE('.ChatTurns::NAKANOS_SQL.', 0)) as nakanos')
            ->selectRaw('max(answers.created_at) as last_turn_at');

        if ($filters->sort === TurnSort::Cost) {
            // Unpriced projects last on both drivers: SQL Server sorts nulls first.
            $query->orderByRaw("CASE WHEN sum({$cost}) IS NULL THEN 1 ELSE 0 END")->orderByRaw("sum({$cost}) DESC");
        }

        return $query->orderByRaw('max(answers.id) DESC')->get()->map(fn (object $row): ChatProjectData => new ChatProjectData(
            projectId: (int) $row->project_id,
            name: (string) $row->name,
            turns: (int) $row->turns,
            failed: (int) $row->failed,
            tokens: (int) $row->tokens,
            cost: $row->cost === null ? null : (float) $row->cost,
            nakanos: (int) $row->nakanos,
            lastTurnAt: Carbon::parse($row->last_turn_at),
        ));
    }
}
