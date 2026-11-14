<?php

declare(strict_types=1);

namespace App\Exceptions\Feedback;

use App\Models\Message;

final class CannotRateMessage extends FeedbackException
{
    public static function for(Message $message): self
    {
        return new self("Message [{$message->id}] is not a finished answer of the agent.");
    }
}
