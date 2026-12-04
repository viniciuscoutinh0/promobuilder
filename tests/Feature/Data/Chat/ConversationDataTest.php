<?php

declare(strict_types=1);

use App\Data\Chat\ConversationData;
use App\Enums\MessageKind;
use App\Enums\MessagePresentation;
use App\Enums\MessageStatus;
use App\Models\Message;
use App\Models\Project;

function conversationOf(Project $project): ConversationData
{
    return new ConversationData($project->messages()->oldest('id')->get());
}

it('finds the open round only while it is the last message', function (): void {
    $project = Project::factory()->create();
    $round = Message::factory()->for($project)->questionRound()->create();

    expect(conversationOf($project)->openRound()?->is($round))->toBeTrue();

    Message::factory()->for($project)->create(['kind' => MessageKind::Answers]);

    expect(conversationOf($project)->openRound())->toBeNull();
});

it('offers to retry only the last answer to a typed request, and not while one runs', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['kind' => MessageKind::Prompt]);
    $answer = Message::factory()->for($project)->assistant()->create();

    expect(conversationOf($project)->retryable()?->is($answer))->toBeTrue();

    Message::factory()->for($project)->create(['kind' => MessageKind::RuntimeFix]);
    $fix = Message::factory()->for($project)->assistant()->create();

    expect(conversationOf($project)->retryable())->toBeNull();

    $fix->update(['status' => MessageStatus::Running]);

    expect(conversationOf($project)->isBusy())->toBeTrue();
});

it('presents sent answers under their round and a failed answer as failed', function (): void {
    $project = Project::factory()->create();
    $round = Message::factory()->for($project)->questionRound()->create();
    $answers = Message::factory()->for($project)->create(['kind' => MessageKind::Answers, 'answers' => ['q1' => ['options' => ['a'], 'other' => null]]]);
    $failed = Message::factory()->for($project)->assistant()->create(['status' => MessageStatus::Failed, 'plan_mode' => true]);
    $conversation = conversationOf($project);

    expect($conversation->presentation($round))->toBe(MessagePresentation::Questions)
        ->and($conversation->roundOf($answers)?->is($round))->toBeTrue()
        ->and($conversation->presentation($answers))->toBe(MessagePresentation::SentAnswers)
        ->and($conversation->presentation($failed))->toBe(MessagePresentation::Failed);
});
