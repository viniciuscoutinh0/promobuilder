<?php

declare(strict_types=1);

namespace App\Queries\Admin\Chats;

use App\Data\Admin\ChatTurnFiltersData;
use App\Data\Admin\ChatTurnTotalsData;
use App\Enums\MessageStatus;

/**
 * Sums over the turns the filters select, and which models spent tokens without a price.
 */
final readonly class ChatTurnTotalsQuery
{
    private const int UNPRICED_MODELS_LIMIT = 5;

    public function __construct(private ChatTurns $turns) {}

    public function handle(ChatTurnFiltersData $filters): ChatTurnTotalsData
    {
        $cost = ChatTurns::COST_SQL;
        $spent = ChatTurns::SPENT_SQL;

        $row = $this->turns->filtered($filters)->toBase()
            ->selectRaw('count(*) as answers')
            ->selectRaw('sum(CASE WHEN answers.status = ? THEN 1 ELSE 0 END) as failed', [MessageStatus::Failed->value])
            // Token sums go past an int over months of answers on SQL Server.
            ->selectRaw('sum(CAST(answers.input_tokens AS BIGINT)) as input_tokens')
            ->selectRaw('sum(CAST(COALESCE(answers.cached_input_tokens, 0) AS BIGINT)) as cache_read_tokens')
            ->selectRaw('sum(CAST(COALESCE(answers.cache_write_tokens, 0) AS BIGINT)) as cache_write_tokens')
            ->selectRaw('sum(CAST(answers.output_tokens AS BIGINT)) as output_tokens')
            ->selectRaw('sum(CAST(COALESCE(answers.reasoning_tokens, 0) AS BIGINT)) as reasoning_tokens')
            ->selectRaw("sum({$cost}) as cost")
            ->selectRaw('sum(COALESCE('.ChatTurns::NAKANOS_SQL.', 0)) as nakanos')
            ->selectRaw("sum(CASE WHEN ({$cost}) IS NULL THEN 0 ELSE 1 END) as priced")
            ->selectRaw("sum(CASE WHEN ({$cost}) IS NULL AND {$spent} THEN 1 ELSE 0 END) as unpriced")
            ->first();

        $unpricedModels = $this->turns->filtered($filters)->toBase()
            ->whereRaw("({$cost}) IS NULL AND {$spent}")
            ->whereNotNull('answers.model')
            ->groupBy('providers.name', 'answers.model')
            ->selectRaw('providers.name as provider, answers.model as model, count(*) as answers')
            ->orderByRaw('count(*) desc')
            ->limit(self::UNPRICED_MODELS_LIMIT)
            ->get()
            ->map(fn (object $model): array => ['provider' => $model->provider, 'model' => (string) $model->model, 'answers' => (int) $model->answers])
            ->all();

        return new ChatTurnTotalsData(
            answers: (int) ($row->answers ?? 0),
            failed: (int) ($row->failed ?? 0),
            inputTokens: (int) ($row->input_tokens ?? 0),
            cacheReadTokens: (int) ($row->cache_read_tokens ?? 0),
            cacheWriteTokens: (int) ($row->cache_write_tokens ?? 0),
            outputTokens: (int) ($row->output_tokens ?? 0),
            reasoningTokens: (int) ($row->reasoning_tokens ?? 0),
            cost: (float) ($row->cost ?? 0),
            nakanos: (int) ($row->nakanos ?? 0),
            priced: (int) ($row->priced ?? 0),
            unpriced: (int) ($row->unpriced ?? 0),
            unpricedModels: array_values($unpricedModels),
        );
    }
}
