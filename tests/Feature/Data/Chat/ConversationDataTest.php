<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Enums\MessagePresentation;
use App\Enums\MessageStatus;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Chat\ConversationQuery;

it('presents sent answers under their round and a failed answer as failed', function (): void {
    $project = Project::factory()->create();
    $round = Message::factory()->for($project)->questionRound()->create();
    $answers = Message::factory()->for($project)->create(['kind' => MessageKind::Answers, 'answers' => ['q1' => ['options' => ['a'], 'other' => null]]]);
    $failed = Message::factory()->for($project)->assistant()->create(['status' => MessageStatus::Failed, 'plan_mode' => true]);
    $conversation = app(ConversationQuery::class)->handle($project);

    expect($conversation->presentation($round))->toBe(MessagePresentation::Questions)
        ->and($conversation->roundOf($answers)?->is($round))->toBeTrue()
        ->and($conversation->presentation($answers))->toBe(MessagePresentation::SentAnswers)
        ->and($conversation->presentation($failed))->toBe(MessagePresentation::Failed);
});
