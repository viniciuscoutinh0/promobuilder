<?php

declare(strict_types=1);

use App\Actions\Feedback\RateAnswer;
use App\Enums\FeedbackRating;
use App\Enums\FeedbackReason;
use App\Exceptions\Feedback\CannotRateMessage;
use App\Models\Message;
use App\Models\MessageFeedback;
use App\Models\User;

it('records a thumbs up on a finished answer', function (): void {
    $answer = Message::factory()->assistant()->create();
    $user = User::factory()->create();

    $feedback = app(RateAnswer::class)->handle($answer, $user, FeedbackRating::Up);

    expect($feedback->message_id)->toBe($answer->id)
        ->and($feedback->user_id)->toBe($user->id)
        ->and($feedback->rating)->toBe(FeedbackRating::Up)
        ->and($feedback->reason)->toBeNull();
});

it('keeps one vote per person and answer, replacing it when they change their mind', function (): void {
    $answer = Message::factory()->assistant()->create();
    $user = User::factory()->create();

    app(RateAnswer::class)->handle($answer, $user, FeedbackRating::Down, FeedbackReason::NotWorking, 'A tela ficou branca.');
    $down = MessageFeedback::query()->sole();
    app(RateAnswer::class)->handle($answer, $user, FeedbackRating::Up);

    $up = MessageFeedback::query()->sole();
    expect($down->reason)->toBe(FeedbackReason::NotWorking)
        ->and($down->comment)->toBe('A tela ficou branca.')
        ->and($up->rating)->toBe(FeedbackRating::Up)
        ->and($up->reason)->toBeNull()
        ->and($up->comment)->toBeNull();
});

it('keeps the votes of different people apart', function (): void {
    $answer = Message::factory()->assistant()->create();

    app(RateAnswer::class)->handle($answer, User::factory()->create(), FeedbackRating::Up);
    app(RateAnswer::class)->handle($answer, User::factory()->create(), FeedbackRating::Down);

    expect(MessageFeedback::query()->count())->toBe(2);
});

it('drops a blank comment', function (): void {
    $answer = Message::factory()->assistant()->create();

    $feedback = app(RateAnswer::class)->handle($answer, User::factory()->create(), FeedbackRating::Down, null, '   ');

    expect($feedback->comment)->toBeNull();
});

it('only rates finished answers of the agent', function (Closure $message): void {
    expect(fn () => app(RateAnswer::class)->handle($message(), User::factory()->create(), FeedbackRating::Up))
        ->toThrow(CannotRateMessage::class);
})->with([
    'a person\'s prompt' => [fn () => Message::factory()->create()],
    'an answer still running' => [fn () => Message::factory()->pending()->create()],
]);
