<?php

declare(strict_types=1);

use App\Data\Admin\ChatTurnFiltersData;
use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Enums\NakanoTransactionKind;
use App\Enums\TurnKind;
use App\Enums\TurnSort;
use App\Models\AgentSkill;
use App\Models\AiModel;
use App\Models\Message;
use App\Models\NakanoTransaction;
use App\Models\Project;
use App\Models\User;
use App\Queries\Admin\Chats\ChatTurns;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * A request and the answer of the agent to it, in a project.
 */
function chatTurn(Project $project, array $answer = [], array $request = []): Message
{
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, ...$request]);

    return Message::factory()->for($project)->assistant()->create($answer);
}

function turnIds(ChatTurnFiltersData $filters): array
{
    return app(ChatTurns::class)->page($filters)->pluck('id')->all();
}

it('pairs each answer with the last request sent before it, newest first', function (): void {
    $project = Project::factory()->create(['name' => 'Estoque']);
    $first = chatTurn($project, request: ['content' => 'Crie a tela de estoque']);
    $second = chatTurn($project, request: ['content' => 'Adicione um filtro']);

    $turns = app(ChatTurns::class)->page(new ChatTurnFiltersData);

    expect($turns->pluck('id')->all())->toBe([$second->id, $first->id])
        ->and($turns->first())
        ->request->toBe('Adicione um filtro')
        ->userName->toBe($project->owner->name)
        ->projectName->toBe('Estoque');
});

it('prices an answer at the current price of its model, cache at its own price or as input', function (): void {
    $model = AiModel::factory()->create(['input_price' => '2', 'cache_read_price' => '0.5', 'cache_write_price' => null, 'output_price' => '10']);
    $turn = chatTurn(Project::factory()->create(), [
        'ai_provider_id' => $model->ai_provider_id,
        'model' => $model->name,
        'input_tokens' => 1_000_000,
        'cached_input_tokens' => 400_000,
        'cache_write_tokens' => 100_000,
        'output_tokens' => 50_000,
    ]);

    // 500k uncached × $2 + 400k cache read × $0.50 + 100k cache write × $2 (input) + 50k output × $10, per million.
    expect(app(ChatTurns::class)->page(new ChatTurnFiltersData)->sole()->cost)->toEqualWithDelta(1.0 + 0.2 + 0.2 + 0.5, 0.000001)
        ->and($turn->id)->toBe(app(ChatTurns::class)->page(new ChatTurnFiltersData)->sole()->id);
});

it('has no cost for a model without price, or under another provider', function (): void {
    $priced = AiModel::factory()->create();
    $unpriced = AiModel::factory()->unpriced()->create();
    chatTurn(Project::factory()->create(), ['ai_provider_id' => $unpriced->ai_provider_id, 'model' => $unpriced->name, 'input_tokens' => 10]);
    chatTurn(Project::factory()->create(), ['ai_provider_id' => $unpriced->ai_provider_id, 'model' => $priced->name, 'input_tokens' => 10]);

    expect(app(ChatTurns::class)->page(new ChatTurnFiltersData)->pluck('cost')->all())->toBe([null, null]);
});

it('filters by period, user, project, model, skill and kind', function (): void {
    $project = Project::factory()->create();
    $other = Project::factory()->create();
    $skill = AgentSkill::factory()->create();
    $old = chatTurn($project, ['created_at' => now()->subDays(40)]);
    $mine = chatTurn($project, ['model' => 'gpt-a']);
    $theirs = chatTurn($other, ['model' => 'gpt-b']);
    $fix = chatTurn($project, request: ['kind' => MessageKind::Autofix, 'autofix_attempt' => 1]);
    $interview = chatTurn($project, request: ['kind' => MessageKind::Answers]);
    $mine->skillsUsed()->attach($skill);

    expect(turnIds(new ChatTurnFiltersData(days: 30)))->not->toContain($old->id)
        ->and(turnIds(new ChatTurnFiltersData(days: null)))->toContain($old->id)
        ->and(turnIds(new ChatTurnFiltersData(userId: $other->owner_id)))->toBe([$theirs->id])
        ->and(turnIds(new ChatTurnFiltersData(projectId: $other->id)))->toBe([$theirs->id])
        ->and(turnIds(new ChatTurnFiltersData(model: 'gpt-a')))->toBe([$mine->id])
        ->and(turnIds(new ChatTurnFiltersData(skillId: $skill->id)))->toBe([$mine->id])
        ->and(turnIds(new ChatTurnFiltersData(kind: TurnKind::Fix)))->toBe([$fix->id])
        ->and(turnIds(new ChatTurnFiltersData(kind: TurnKind::Interview)))->toBe([$interview->id])
        ->and(turnIds(new ChatTurnFiltersData(days: 30, kind: TurnKind::Request)))->toBe([$theirs->id, $mine->id]);
});

it('keeps only failed answers and fixes when asked for problems', function (): void {
    $project = Project::factory()->create();
    chatTurn($project);
    $failed = chatTurn($project, ['status' => MessageStatus::Failed]);
    $fix = chatTurn($project, request: ['kind' => MessageKind::RuntimeFix]);

    expect(turnIds(new ChatTurnFiltersData(onlyProblems: true)))->toBe([$fix->id, $failed->id]);
});

it('sorts by cost, unpriced answers last', function (): void {
    $model = AiModel::factory()->create(['input_price' => '1', 'output_price' => '1']);
    $project = Project::factory()->create();
    $cheap = chatTurn($project, ['ai_provider_id' => $model->ai_provider_id, 'model' => $model->name, 'input_tokens' => 100]);
    $unpriced = chatTurn($project, ['model' => 'unknown', 'input_tokens' => 1_000_000]);
    $dear = chatTurn($project, ['ai_provider_id' => $model->ai_provider_id, 'model' => $model->name, 'input_tokens' => 9000]);

    expect(turnIds(new ChatTurnFiltersData(sort: TurnSort::Cost)))->toBe([$dear->id, $cheap->id, $unpriced->id]);
});

it('lists an answer with no request before it', function (): void {
    $answer = Message::factory()->assistant()->create();

    expect(app(ChatTurns::class)->page(new ChatTurnFiltersData)->sole())
        ->id->toBe($answer->id)
        ->requestId->toBeNull()
        ->userName->toBeNull();
});

it('lists the answers of people who left with the request but no user', function (): void {
    $project = Project::factory()->create();
    $user = User::factory()->create();
    $turn = chatTurn($project, request: ['user_id' => $user->id]);
    $user->delete();

    expect(app(ChatTurns::class)->page(new ChatTurnFiltersData)->sole())->id->toBe($turn->id)->userName->toBeNull();
});

it('finds the turn of an answer, with the request it answers', function (): void {
    $project = Project::factory()->create();
    $request = Message::factory()->for($project)->create(['content' => 'Crie a tela', 'user_id' => $project->owner_id]);
    $answer = Message::factory()->for($project)->assistant()->create();

    expect(app(ChatTurns::class)->find($answer->id))
        ->id->toBe($answer->id)
        ->requestId->toBe($request->id)
        ->request->toBe('Crie a tela');
});

it('finds no turn for a request', function (): void {
    $request = Message::factory()->create();

    expect(fn () => app(ChatTurns::class)->find($request->id))->toThrow(ModelNotFoundException::class);
});

it('lists the turns of one project, oldest first', function (): void {
    $project = Project::factory()->create();
    $first = Message::factory()->for($project)->assistant()->create();
    Message::factory()->assistant()->create();
    $second = Message::factory()->for($project)->assistant()->create();

    expect(app(ChatTurns::class)->forProject($project->id)->pluck('id')->all())->toBe([$first->id, $second->id]);
});

it('carries the nakanos each answer charged', function (): void {
    $project = Project::factory()->create();
    $answer = chatTurn($project);
    chatTurn($project);
    NakanoTransaction::factory()->create(['user_id' => $project->owner_id, 'amount' => -7, 'kind' => NakanoTransactionKind::Answer, 'message_id' => $answer->id]);

    $turns = app(ChatTurns::class)->forProject($project->id);

    expect($turns->pluck('nakanos')->all())->toBe([7, null]);
});
