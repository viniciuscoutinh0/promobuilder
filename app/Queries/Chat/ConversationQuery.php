<?php

declare(strict_types=1);

namespace App\Queries\Chat;

use App\Data\Chat\ConversationData;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Models\Message;
use App\Models\NakanoTransaction;
use App\Models\Project;

/**
 * A project's chat for the page. The open round, the pending draft and the request an answer
 * answers come from the queries the Actions check, so the page offers only what they accept. Each
 * message carries nakanos_charged: what it charged, or null.
 */
final readonly class ConversationQuery
{
    public function __construct(
        private OpenQuestionRoundQuery $openRound,
        private PendingSpecDraftQuery $pendingDraft,
        private PreviousRequestQuery $previousRequest,
    ) {}

    public function handle(Project $project): ConversationData
    {
        $messages = $project->messages()
            ->with('user')
            ->leftJoinSub(NakanoTransaction::chargedPerAnswer(), 'charges', 'charges.message_id', '=', 'messages.id')
            ->select('messages.*', 'charges.nakanos as nakanos_charged')
            ->oldest('messages.id')
            ->get();
        $activeAnswer = $messages->first(fn (Message $message): bool => ! $message->status->isFinal());

        return new ConversationData(
            $messages,
            $activeAnswer,
            $this->openRound->handle($project),
            $this->pendingDraft->handle($project),
            $activeAnswer === null ? $this->retryable($messages->last(fn (Message $message): bool => $message->role === MessageRole::Assistant)) : null,
        );
    }

    /**
     * Only the last answer is redone, and only when it answered a typed request (RetryAnswer).
     */
    private function retryable(?Message $lastAnswer): ?Message
    {
        return $lastAnswer !== null && $this->previousRequest->handle($lastAnswer)?->kind === MessageKind::Prompt ? $lastAnswer : null;
    }
}
