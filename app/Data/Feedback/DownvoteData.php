<?php

declare(strict_types=1);

namespace App\Data\Feedback;

use App\Enums\FeedbackReason;

/**
 * A thumbs down on one of the project's answers, as the agent sees it.
 */
final readonly class DownvoteData
{
    public function __construct(
        public ?FeedbackReason $reason,
        public ?string $comment,
        public string $prompt,
    ) {}
}
