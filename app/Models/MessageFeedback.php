<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FeedbackRating;
use App\Enums\FeedbackReason;
use Database\Factories\MessageFeedbackFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MessageFeedback extends Model
{
    /** @use HasFactory<MessageFeedbackFactory> */
    use HasFactory;

    protected $table = 'message_feedback';

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => FeedbackRating::class,
            'reason' => FeedbackReason::class,
        ];
    }
}
