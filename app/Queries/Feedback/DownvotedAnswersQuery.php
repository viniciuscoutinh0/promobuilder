<?php

declare(strict_types=1);

namespace App\Queries\Feedback;

use App\Enums\FeedbackRating;
use App\Enums\FeedbackReason;
use App\Models\MessageFeedback;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class DownvotedAnswersQuery
{
    /**
     * @return LengthAwarePaginator<int, MessageFeedback>
     */
    public function handle(?FeedbackReason $reason = null, ?int $days = null): LengthAwarePaginator
    {
        return MessageFeedback::query()
            ->with(['message:id,project_id,content', 'message.project:id,name,slug', 'message.version:id,message_id,number', 'user:id,name'])
            ->where('rating', FeedbackRating::Down->value)
            ->when($reason, fn ($query) => $query->where('reason', $reason?->value))
            ->when($days, fn ($query) => $query->where('created_at', '>=', now()->subDays((int) $days)))
            ->latest()
            ->latest('id')
            ->paginate(25);
    }
}
