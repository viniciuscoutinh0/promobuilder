<?php

declare(strict_types=1);

use App\Data\Admin\ChatTurnFiltersData;
use App\Enums\MessageStatus;
use App\Enums\TurnSort;
use App\Models\AiModel;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Admin\Chats\ChatProjectsQuery;

it('sums the turns of each project, the latest first', function (): void {
    $model = AiModel::factory()->create(['input_price' => '1', 'output_price' => '1']);
    $priced = ['ai_provider_id' => $model->ai_provider_id, 'model' => $model->name];
    $old = Project::factory()->create(['name' => 'Antigo']);
    $new = Project::factory()->create(['name' => 'Novo']);
    Message::factory()->for($old)->assistant()->create([...$priced, 'input_tokens' => 1_000_000, 'output_tokens' => 1_000_000]);
    Message::factory()->for($old)->assistant()->create([...$priced, 'input_tokens' => 1_000_000, 'status' => MessageStatus::Failed]);
    Message::factory()->for($new)->assistant()->create(['model' => 'mystery', 'input_tokens' => 10]);
    Project::factory()->create(['name' => 'Sem chat']);

    $projects = app(ChatProjectsQuery::class)->handle(new ChatTurnFiltersData);

    expect($projects->pluck('name')->all())->toBe(['Novo', 'Antigo'])
        ->and($projects->last())
        ->projectId->toBe($old->id)
        ->turns->toBe(2)
        ->failed->toBe(1)
        ->tokens->toBe(3_000_000)
        ->and($projects->last()->cost)->toEqualWithDelta(3.0, 0.000001)
        ->and($projects->first()->cost)->toBeNull();
});

it('keeps every project whatever project the filters select, and sorts by cost', function (): void {
    $model = AiModel::factory()->create(['input_price' => '1', 'output_price' => '1']);
    $priced = ['ai_provider_id' => $model->ai_provider_id, 'model' => $model->name];
    $cheap = Project::factory()->create(['name' => 'Barato']);
    $dear = Project::factory()->create(['name' => 'Caro']);
    $unpriced = Project::factory()->create(['name' => 'Sem preço']);
    Message::factory()->for($dear)->assistant()->create([...$priced, 'input_tokens' => 2_000_000]);
    Message::factory()->for($cheap)->assistant()->create([...$priced, 'input_tokens' => 1_000_000]);
    Message::factory()->for($unpriced)->assistant()->create(['model' => 'mystery']);

    $projects = app(ChatProjectsQuery::class)->handle(new ChatTurnFiltersData(projectId: $cheap->id, sort: TurnSort::Cost));

    expect($projects->pluck('name')->all())->toBe(['Caro', 'Barato', 'Sem preço']);
});

it('counts only the turns the other filters keep', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create(['model' => 'a']);
    Message::factory()->for($project)->assistant()->create(['model' => 'b']);

    expect(app(ChatProjectsQuery::class)->handle(new ChatTurnFiltersData(model: 'a'))->sole()->turns)->toBe(1);
});
