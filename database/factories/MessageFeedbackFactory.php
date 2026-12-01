<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FeedbackRating;
use App\Enums\FeedbackReason;
use App\Models\Message;
use App\Models\MessageFeedback;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MessageFeedback>
 */
final class MessageFeedbackFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'message_id' => Message::factory()->assistant(),
            'user_id' => User::factory(),
            'rating' => FeedbackRating::Up,
            'reason' => null,
            'comment' => null,
        ];
    }

    public function down(FeedbackReason $reason = FeedbackReason::Other): static
    {
        return $this->state(fn (array $attributes): array => ['rating' => FeedbackRating::Down, 'reason' => $reason]);
    }
}
