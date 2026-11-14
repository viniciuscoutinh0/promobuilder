<?php

declare(strict_types=1);

namespace App\Queries\Feedback;

use App\Data\Feedback\DownvoteData;
use App\Enums\FeedbackRating;
use App\Enums\MessageRole;
use App\Models\MessageFeedback;
use App\Models\Project;

/**
 * The project's latest thumbs down, each with the prompt its answer replied to, for the agent's
 * instructions (ADR 0004).
 */
final readonly class RecentDownvotesQuery
{
    private const int LIMIT = 5;

    /**
     * @return list<DownvoteData>
     */
    public function handle(Project $project): array
    {
        $feedback = MessageFeedback::query()
            ->where('rating', FeedbackRating::Down->value)
            ->whereIn('message_id', $project->messages()->select('id'))
            ->latest()
            ->latest('id')
            ->limit(self::LIMIT)
            ->get(['id', 'message_id', 'reason', 'comment', 'created_at']);

        return $feedback->map(fn (MessageFeedback $vote): DownvoteData => new DownvoteData(
            $vote->reason,
            $vote->comment,
            (string) $project->messages()
                ->where('id', '<', $vote->message_id)
                ->where('role', MessageRole::User->value)
                ->latest('id')
                ->value('content'),
        ))->values()->all();
    }
}
