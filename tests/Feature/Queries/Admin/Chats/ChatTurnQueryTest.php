<?php

declare(strict_types=1);

use App\Models\AgentSkill;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Admin\Chats\ChatTurnQuery;
use Illuminate\Database\Eloquent\ModelNotFoundException;

it('returns the turn with the answer text, activity and skills', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['content' => 'Crie a tela', 'user_id' => $project->owner_id]);
    $answer = Message::factory()->for($project)->assistant()->create([
        'content' => 'Criei.',
        'activity' => [['type' => 'tool', 'name' => 'list_files', 'label' => 'Analisando os arquivos', 'ok' => true, 'arguments' => '{}']],
    ]);
    $answer->skillsUsed()->attach($skill = AgentSkill::factory()->create());

    $turn = app(ChatTurnQuery::class)->handle($answer->id);

    expect($turn)
        ->content->toBe('Criei.')
        ->request_content->toBe('Crie a tela')
        ->activity->toHaveCount(1)
        ->and($turn->skillsUsed->modelKeys())->toBe([$skill->id]);
});

it('finds no turn for a request', function (): void {
    $request = Message::factory()->create();

    expect(fn () => app(ChatTurnQuery::class)->handle($request->id))->toThrow(ModelNotFoundException::class);
});
