<?php

declare(strict_types=1);

use App\Data\Admin\ChatTurnFiltersData;
use App\Enums\MessageStatus;
use App\Enums\NakanoTransactionKind;
use App\Models\AiModel;
use App\Models\Message;
use App\Models\NakanoTransaction;
use App\Models\Project;
use App\Queries\Admin\Chats\ChatTurnTotalsQuery;

it('sums tokens and cost and counts failures and unpriced answers', function (): void {
    $model = AiModel::factory()->create(['input_price' => '1', 'cache_read_price' => null, 'output_price' => '2']);
    $project = Project::factory()->create();
    $priced = ['ai_provider_id' => $model->ai_provider_id, 'model' => $model->name];
    Message::factory()->for($project)->assistant()->create([...$priced, 'input_tokens' => 1_000_000, 'cached_input_tokens' => 600_000, 'output_tokens' => 500_000, 'reasoning_tokens' => 100]);
    Message::factory()->for($project)->assistant()->create([...$priced, 'status' => MessageStatus::Failed, 'input_tokens' => 1_000_000]);
    Message::factory()->for($project)->assistant()->create(['model' => 'mystery', 'input_tokens' => 300, 'output_tokens' => 20]);
    Message::factory()->for($project)->assistant()->create(['model' => 'mystery', 'status' => MessageStatus::Failed]);

    $totals = app(ChatTurnTotalsQuery::class)->handle(new ChatTurnFiltersData);

    expect($totals)
        ->answers->toBe(4)
        ->failed->toBe(2)
        ->inputTokens->toBe(2_000_300)
        ->cacheReadTokens->toBe(600_000)
        ->outputTokens->toBe(500_020)
        ->reasoningTokens->toBe(100)
        ->priced->toBe(2)
        ->unpriced->toBe(1)
        ->unpricedModels->toBe([['provider' => null, 'model' => 'mystery', 'answers' => 1]])
        ->and($totals->knownCost())->toEqualWithDelta(2.0 + 1.0, 0.000001)
        ->and($totals->errorRate())->toBe(0.5)
        ->and($totals->averageCost())->toEqualWithDelta(1.5, 0.000001);
});

it('is empty without answers', function (): void {
    $totals = app(ChatTurnTotalsQuery::class)->handle(new ChatTurnFiltersData);

    expect($totals)->answers->toBe(0)->cost->toBe(0.0)
        ->and($totals->knownCost())->toBeNull()
        ->and($totals->errorRate())->toBeNull()
        ->and($totals->averageCost())->toBeNull();
});

it('sums the nakanos the answers charged', function (): void {
    $project = Project::factory()->create();
    foreach ([-3, -4] as $amount) {
        NakanoTransaction::factory()->create(['user_id' => $project->owner_id, 'amount' => $amount, 'kind' => NakanoTransactionKind::Answer, 'message_id' => Message::factory()->for($project)->assistant()->create()->id]);
    }
    NakanoTransaction::factory()->create(['amount' => 500]);

    expect(app(ChatTurnTotalsQuery::class)->handle(new ChatTurnFiltersData)->nakanos)->toBe(7);
});
