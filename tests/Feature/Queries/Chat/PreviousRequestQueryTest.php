<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Chat\PreviousRequestQuery;

it('finds the last request before a message in the same project', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['content' => 'Primeiro']);
    $request = Message::factory()->for($project)->create(['content' => 'Segundo']);
    $answer = Message::factory()->for($project)->assistant()->create();
    Message::factory()->for($project)->create(['content' => 'Depois']);
    Message::factory()->for(Project::factory())->create();

    expect(app(PreviousRequestQuery::class)->handle($answer)?->is($request))->toBeTrue();
});

it('finds the last request of a kind, skipping the others', function (): void {
    $project = Project::factory()->create();
    $typed = Message::factory()->for($project)->create(['kind' => MessageKind::Prompt]);
    $answers = Message::factory()->for($project)->create(['kind' => MessageKind::Answers]);

    expect(app(PreviousRequestQuery::class)->handle($answers, MessageKind::Prompt)?->is($typed))->toBeTrue()
        ->and(app(PreviousRequestQuery::class)->handle($typed))->toBeNull();
});

it('finds the last typed request of the conversation, skipping fixes and answers', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['kind' => MessageKind::Prompt]);
    $typed = Message::factory()->for($project)->create(['kind' => MessageKind::Prompt]);
    Message::factory()->for($project)->create(['kind' => MessageKind::Autofix]);

    expect(app(PreviousRequestQuery::class)->latestIn($project, MessageKind::Prompt)?->is($typed))->toBeTrue()
        ->and(app(PreviousRequestQuery::class)->latestIn(Project::factory()->create()))->toBeNull();
});
