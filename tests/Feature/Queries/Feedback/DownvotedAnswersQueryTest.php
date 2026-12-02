<?php

declare(strict_types=1);

use App\Enums\FeedbackRating;
use App\Enums\FeedbackReason;
use App\Models\AgentSkill;
use App\Models\MessageFeedback;
use App\Queries\Feedback\DownvotedAnswersQuery;

it('lists thumbs down, newest first, with their answer and project', function (): void {
    $older = MessageFeedback::factory()->down(FeedbackReason::BadVisual)->create(['created_at' => now()->subDay()]);
    $newer = MessageFeedback::factory()->down(FeedbackReason::NotWorking)->create();
    MessageFeedback::factory()->create(['rating' => FeedbackRating::Up]);

    $page = app(DownvotedAnswersQuery::class)->handle();

    expect($page->pluck('id')->all())->toBe([$newer->id, $older->id])
        ->and($page->first()->relationLoaded('message'))->toBeTrue()
        ->and($page->first()->message->relationLoaded('project'))->toBeTrue();
});

it('filters by reason and by how recent the vote is', function (): void {
    $recent = MessageFeedback::factory()->down(FeedbackReason::NotWorking)->create();
    MessageFeedback::factory()->down(FeedbackReason::BadVisual)->create();
    MessageFeedback::factory()->down(FeedbackReason::NotWorking)->create(['created_at' => now()->subDays(40)]);

    $page = app(DownvotedAnswersQuery::class)->handle(FeedbackReason::NotWorking, days: 30);

    expect($page->pluck('id')->all())->toBe([$recent->id]);
});

it('filters by a skill the answer followed and loads the skills of each answer', function (): void {
    $skill = AgentSkill::factory()->create();
    $withSkill = MessageFeedback::factory()->down(FeedbackReason::BadVisual)->create();
    $withSkill->message->skillsUsed()->attach($skill);
    MessageFeedback::factory()->down(FeedbackReason::BadVisual)->create();

    $page = app(DownvotedAnswersQuery::class)->handle(skillId: $skill->id);

    expect($page->pluck('id')->all())->toBe([$withSkill->id])
        ->and($page->first()->message->skillsUsed->pluck('id')->all())->toBe([$skill->id]);
});
