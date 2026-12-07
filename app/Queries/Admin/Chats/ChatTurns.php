<?php

declare(strict_types=1);

namespace App\Queries\Admin\Chats;

use App\Data\Admin\ChatTurnFiltersData;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\TurnKind;
use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * The turns of the chats, for the admin's analysis: each answer of the agent with the request it
 * answers (the last one the person sent before it), who sent it, and its cost at the current price
 * of its model (ADR 0009). Shared by the list, its totals and the detail page.
 */
final readonly class ChatTurns
{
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
     * Every turn, unfiltered and unselected, aliased answers, requests, users, projects, providers and prices.
     *
     * @return Builder<Message>
     */
    public function query(?int $days = null): Builder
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
     * What a row of the list or the history shows.
     *
     * @param  Builder<Message>  $query
     * @return Builder<Message>
     */
    public function selectRow(Builder $query): Builder
    {
        return $query->select([
            'answers.id', 'answers.project_id', 'answers.status', 'answers.model', 'answers.ai_provider_id',
            'answers.input_tokens', 'answers.output_tokens', 'answers.cached_input_tokens', 'answers.cache_write_tokens',
            'answers.reasoning_tokens', 'answers.steps', 'answers.tool_calls', 'answers.created_at', 'answers.request_id',
            'requests.kind as request_kind', 'requests.content as request_content', 'requests.autofix_attempt as request_autofix_attempt',
            'requests.user_id as request_user_id', 'users.name as user_name', 'projects.name as project_name',
            'projects.slug as project_slug', 'providers.name as provider_name',
        ])->selectRaw(self::COST_SQL.' as cost_usd');
    }
}
