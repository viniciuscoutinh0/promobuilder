<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Enums\SpecDraftState;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Chat\ConversationQuery;

it('lists the messages oldest first with the open round and the pending draft', function (): void {
    $project = Project::factory()->create();
    $draft = Message::factory()->for($project)->assistant()->create(['plan_mode' => true, 'spec_state' => SpecDraftState::Pending, 'spec_draft' => '# Spec']);
    $round = Message::factory()->for($project)->questionRound()->create();

    $conversation = app(ConversationQuery::class)->handle($project);

    expect($conversation->messages->modelKeys())->toBe([$draft->id, $round->id])
        ->and($conversation->openRound?->is($round))->toBeTrue()
        ->and($conversation->pendingDraft?->is($draft))->toBeTrue();
});

it('offers to retry only the last answer to a typed request, and not while one runs', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['kind' => MessageKind::Prompt]);
    $answer = Message::factory()->for($project)->assistant()->create();

    expect(app(ConversationQuery::class)->handle($project)->retryable?->is($answer))->toBeTrue();

    Message::factory()->for($project)->create(['kind' => MessageKind::RuntimeFix]);
    $fix = Message::factory()->for($project)->assistant()->create();

    expect(app(ConversationQuery::class)->handle($project)->retryable)->toBeNull();

    $fix->update(['status' => MessageStatus::Running]);
    $conversation = app(ConversationQuery::class)->handle($project);

    expect($conversation->isBusy())->toBeTrue()
        ->and($conversation->activeAnswer?->is($fix))->toBeTrue();
});
