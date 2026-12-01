<?php

declare(strict_types=1);

use App\Actions\Feedback\RateAnswer;
use App\Actions\Feedback\RemoveAnswerRating;
use App\Enums\FeedbackRating;
use App\Models\Message;
use App\Models\MessageFeedback;
use App\Models\User;

it('removes only the vote of that person', function (): void {
    $answer = Message::factory()->assistant()->create();
    $user = User::factory()->create();
    $other = User::factory()->create();
    app(RateAnswer::class)->handle($answer, $user, FeedbackRating::Up);
    app(RateAnswer::class)->handle($answer, $other, FeedbackRating::Down);

    app(RemoveAnswerRating::class)->handle($answer, $user);

    expect(MessageFeedback::query()->sole()->user_id)->toBe($other->id);
});
