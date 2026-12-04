<?php

declare(strict_types=1);

namespace App\Data\Chat;

use App\Enums\MessageKind;
use App\Enums\MessagePresentation;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Message;
use Illuminate\Database\Eloquent\Collection;

/**
 * A project's chat as the page shows it. Which messages the person may act on is decided by
 * ConversationQuery with the same queries the Actions check.
 */
final readonly class ConversationData
{
    /**
     * @param  Collection<int, Message>  $messages  Oldest first.
     * @param  Message|null  $openRound  The agent's round of questions nobody answered yet.
     * @param  Message|null  $pendingDraft  The spec draft waiting for the person's decision.
     * @param  Message|null  $retryable  The answer "Refazer" runs again.
     */
    public function __construct(
        public Collection $messages,
        public ?Message $activeAnswer,
        public ?Message $openRound,
        public ?Message $pendingDraft,
        public ?Message $retryable,
    ) {}

    public function isBusy(): bool
    {
        return $this->activeAnswer !== null;
    }

    /**
     * The round a message of answers answers: the message right before it, when it asked.
     */
    public function roundOf(Message $answers): ?Message
    {
        $round = $this->messages->last(fn (Message $candidate): bool => $candidate->id < $answers->id);

        return $round?->questions !== null ? $round : null;
    }

    public function presentation(Message $message): MessagePresentation
    {
        return match (true) {
            $message->kind === MessageKind::Autofix => MessagePresentation::Autofix,
            $message->kind === MessageKind::Answers && $message->answers !== null && $this->roundOf($message) !== null => MessagePresentation::SentAnswers,
            $message->role === MessageRole::User => MessagePresentation::Request,
            $message->isCancelledAnswer() => MessagePresentation::Cancelled,
            $message->status === MessageStatus::Failed => MessagePresentation::Failed,
            ! $message->status->isFinal() => MessagePresentation::Running,
            $message->questions !== null => MessagePresentation::Questions,
            $message->plan_mode && $message->status === MessageStatus::Completed => MessagePresentation::SpecDraft,
            default => MessagePresentation::Answer,
        };
    }
}
