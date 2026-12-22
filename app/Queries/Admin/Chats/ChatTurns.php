<?php

declare(strict_types=1);

namespace App\Queries\Admin\Chats;

use App\Data\Admin\ChatTurnData;
use App\Data\Admin\ChatTurnFiltersData;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\TurnKind;
use App\Enums\TurnSort;
use App\Models\Message;
use App\Models\NakanoTransaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The turns of the chats, for the admin's analysis: each answer of the agent with the request it
 * answers (the last one the person sent before it), who sent it, its cost at the current price
 * of its model (ADR 0009), and the nakanos it charged (ADR 0010).
 */
final readonly class ChatTurns
{
    private const int PER_PAGE = 25;

    /**
     * USD of an answer: uncached input, cache reads and cache writes (at the input price when the
     * model has none of their own) and output, per million tokens. Null without an input and output price.
     */
    public const string COST_SQL = 'CASE WHEN prices.input_price IS NULL OR prices.output_price IS NULL THEN NULL ELSE ('
        .'(answers.input_tokens - COALESCE(answers.cached_input_tokens, 0) - COALESCE(answers.cache_write_tokens, 0)) * prices.input_price'
        .' + COALESCE(answers.cached_input_tokens, 0) * COALESCE(prices.cache_read_price, prices.input_price)'
        .' + COALESCE(answers.cache_write_tokens, 0) * COALESCE(prices.cache_write_price, prices.input_price)'
        .' + answers.output_tokens * prices.output_price) / 1000000.0 END';

    /**
     * Nakanos an answer charged to the person who asked (ADR 0010); null when it charged none.
     */
    public const string NAKANOS_SQL = 'charges.nakanos';

    /**
     * An answer that spent tokens: one without them failed before calling the model.
     */
    public const string SPENT_SQL = '(answers.input_tokens + answers.output_tokens) > 0';

    /**
     * Every turn, unfiltered and unselected, aliased answers, requests, users, projects, providers and prices.
     *
     * @return Builder<Message>
     */
    private function query(?int $days = null): Builder
    {
        $answers = DB::table('messages as a')
            ->where('a.role', MessageRole::Assistant->value)
            ->when($days !== null, fn (QueryBuilder $query) => $query->where('a.created_at', '>=', now()->subDays((int) $days)))
            ->select('a.*')
            ->selectSub(
                DB::table('messages as r')
                    ->selectRaw('max(r.id)')
                    ->whereColumn('r.project_id', 'a.project_id')
                    ->where('r.role', MessageRole::User->value)
                    ->whereColumn('r.id', '<', 'a.id'),
                'request_id',
            );

        return Message::query()
            ->fromSub($answers, 'answers')
            ->join('projects', 'projects.id', '=', 'answers.project_id')
            ->leftJoin('messages as requests', 'requests.id', '=', 'answers.request_id')
            ->leftJoin('users', 'users.id', '=', 'requests.user_id')
            ->leftJoin('ai_providers as providers', 'providers.id', '=', 'answers.ai_provider_id')
            ->leftJoinSub(NakanoTransaction::chargedPerAnswer(), 'charges', 'charges.message_id', '=', 'answers.id')
            ->leftJoin('ai_models as prices', fn ($join) => $join
                ->on('prices.ai_provider_id', '=', 'answers.ai_provider_id')
                ->on('prices.name', '=', 'answers.model'));
    }

    /**
     * @return Builder<Message>
     */
    public function filtered(ChatTurnFiltersData $filters): Builder
    {
        return $this->query($filters->days)
            ->when($filters->userId, fn (Builder $query) => $query->where('requests.user_id', $filters->userId))
            ->when($filters->projectId, fn (Builder $query) => $query->where('answers.project_id', $filters->projectId))
            ->when($filters->model, fn (Builder $query) => $query->where('answers.model', $filters->model))
            ->when($filters->skillId, fn (Builder $query) => $query->whereExists(fn (QueryBuilder $skills) => $skills
                ->from('agent_skill_message')
                ->whereColumn('agent_skill_message.message_id', 'answers.id')
                ->where('agent_skill_message.agent_skill_id', $filters->skillId)))
            ->when($filters->kind, fn (Builder $query) => $query->whereIn('requests.kind', $filters->kind->requestKinds()))
            ->when($filters->onlyProblems, fn (Builder $query) => $query->where(fn (Builder $problems) => $problems
                ->where('answers.status', MessageStatus::Failed->value)
                ->orWhereIn('requests.kind', TurnKind::Fix->requestKinds())));
    }

    /**
     * @throws ModelNotFoundException When no answer of the agent has that id.
     */
    public function find(int $answerId): ChatTurnData
    {
        return $this->toData($this->selectRow($this->query()->where('answers.id', $answerId))->firstOrFail());
    }

    /**
     * Every turn of a project's chat, oldest first.
     *
     * @return Collection<int, ChatTurnData>
     */
    public function forProject(int $projectId): Collection
    {
        return $this->selectRow($this->query()->where('answers.project_id', $projectId)->orderBy('answers.id'))
            ->get()
            ->map(fn (Message $row): ChatTurnData => $this->toData($row))
            ->toBase();
    }

    /**
     * The page of turns the filters select, newest or most expensive first.
     *
     * @return LengthAwarePaginator<int, ChatTurnData>
     */
    public function page(ChatTurnFiltersData $filters): LengthAwarePaginator
    {
        $query = $this->filtered($filters);

        if ($filters->sort === TurnSort::Cost) {
            self::orderByCostDesc($query, '('.self::COST_SQL.')');
        }

        return $this->selectRow($query->orderByDesc('answers.id'))
            ->paginate(self::PER_PAGE)
            ->through(fn (Message $row): ChatTurnData => $this->toData($row));
    }

    /**
     * The most expensive first and the unpriced last on both drivers: SQL Server sorts nulls first.
     *
     * @param  Builder<Message>|QueryBuilder  $query
     */
    public static function orderByCostDesc(Builder|QueryBuilder $query, string $costSql): void
    {
        $query->orderByRaw("CASE WHEN {$costSql} IS NULL THEN 1 ELSE 0 END")->orderByRaw("{$costSql} DESC");
    }

    /**
     * @param  Builder<Message>  $query
     * @return Builder<Message>
     */
    private function selectRow(Builder $query): Builder
    {
        return $query->select([
            'answers.id', 'answers.project_id', 'answers.status', 'answers.model', 'answers.ai_provider_id',
            'answers.input_tokens', 'answers.output_tokens', 'answers.cached_input_tokens', 'answers.cache_write_tokens',
            'answers.reasoning_tokens', 'answers.steps', 'answers.tool_calls', 'answers.created_at', 'answers.request_id',
            'requests.kind as request_kind', 'requests.content as request_content', 'requests.autofix_attempt as request_autofix_attempt',
            'requests.user_id as request_user_id', 'users.name as user_name', 'projects.name as project_name',
            'projects.slug as project_slug', 'projects.deleted_at as project_deleted_at', 'providers.name as provider_name',
        ])->selectRaw(self::COST_SQL.' as cost_usd')->selectRaw(self::NAKANOS_SQL.' as nakanos');
    }

    private function toData(Message $row): ChatTurnData
    {
        return new ChatTurnData(
            id: $row->id,
            projectId: $row->project_id,
            projectName: (string) $row->getAttribute('project_name'),
            projectSlug: (string) $row->getAttribute('project_slug'),
            projectDeleted: $row->getAttribute('project_deleted_at') !== null,
            requestId: $row->getAttribute('request_id') === null ? null : (int) $row->getAttribute('request_id'),
            request: $row->getAttribute('request_content'),
            userName: $row->getAttribute('user_name'),
            kind: TurnKind::fromRequest(MessageKind::tryFrom((string) $row->getAttribute('request_kind'))),
            autofixAttempt: (int) $row->getAttribute('request_autofix_attempt'),
            status: $row->status,
            model: $row->model,
            providerName: $row->getAttribute('provider_name'),
            inputTokens: (int) $row->input_tokens,
            outputTokens: (int) $row->output_tokens,
            cacheReadTokens: $row->cached_input_tokens,
            cacheWriteTokens: $row->cache_write_tokens,
            reasoningTokens: $row->reasoning_tokens,
            steps: $row->steps,
            toolCalls: $row->tool_calls,
            cost: $row->getAttribute('cost_usd') === null ? null : (float) $row->getAttribute('cost_usd'),
            nakanos: $row->getAttribute('nakanos') === null ? null : (int) $row->getAttribute('nakanos'),
            createdAt: $row->created_at,
        );
    }
}
