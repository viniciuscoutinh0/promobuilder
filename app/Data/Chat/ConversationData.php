<?php

declare(strict_types=1);

namespace App\Data\Chat;

use App\Enums\MessageKind;
use App\Enums\MessagePresentation;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\SpecDraftState;
use App\Models\Message;
use Illuminate\Database\Eloquent\Collection;

/**
 * A project's chat, oldest message first, and what the chat panel derives from it: the open round,
 * the pending spec draft, the answer at work and the one "Refazer" runs again.
 */
final readonly class ConversationData
{
    /**
     * @param  Collection<int, Message>  $messages  Oldest first.
     */
    public function __construct(public Collection $messages) {}

    /**
     * The agent's round of questions nobody answered yet: the last message, when it asks.
     */
    public function openRound(): ?Message
    {
        $last = $this->messages->last();

        return $last?->awaitsAnswers() === true ? $last : null;
    }

    /**
     * The spec draft waiting for the person's decision, if any (ADR 0006).
     */
    public function pendingDraft(): ?Message
    {
        return $this->messages->last(fn (Message $message): bool => $message->spec_state === SpecDraftState::Pending);
    }

    /**
     * The answer queued or being generated, if any.
     */
    public function activeAnswer(): ?Message
    {
        return $this->messages->first(fn (Message $message): bool => ! $message->status->isFinal());
    }

    public function isBusy(): bool
    {
        return $this->activeAnswer() !== null;
    }

    /**
     * The answer "Refazer" runs again: only the last one, finished, and answering a typed request.
     */
    public function retryable(): ?Message
    {
        $answer = $this->messages->last(fn (Message $message): bool => $message->role === MessageRole::Assistant);

        if ($answer === null || $this->isBusy()) {
            return null;
        }

        return $this->requestOf($answer)?->kind === MessageKind::Prompt ? $answer : null;
    }

    /**
     * The last request a person sent before the message (PreviousRequestQuery, in memory).
     */
    public function requestOf(Message $message): ?Message
    {
        return $this->messages->last(fn (Message $candidate): bool => $candidate->id < $message->id && $candidate->role === MessageRole::User);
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
