<?php

declare(strict_types=1);

namespace App\Actions\Feedback;

use App\Enums\FeedbackRating;
use App\Enums\FeedbackReason;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Exceptions\Feedback\CannotRateMessage;
use App\Models\Message;
use App\Models\MessageFeedback;
use App\Models\User;

final readonly class RateAnswer
{
    public function handle(
        Message $answer,
        User $user,
        FeedbackRating $rating,
        ?FeedbackReason $reason = null,
        ?string $comment = null,
    ): MessageFeedback {
        if ($answer->role !== MessageRole::Assistant || $answer->status !== MessageStatus::Completed) {
            throw CannotRateMessage::for($answer);
        }

        $isDown = $rating === FeedbackRating::Down;
        $comment = trim((string) $comment);

        return MessageFeedback::query()->updateOrCreate(
            ['message_id' => $answer->id, 'user_id' => $user->id],
            [
                'rating' => $rating,
                'reason' => $isDown ? $reason : null,
                'comment' => $isDown && $comment !== '' ? $comment : null,
            ],
        );
    }
}
