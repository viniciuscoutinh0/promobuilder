<?php

declare(strict_types=1);

namespace App\Data\Chat;

use App\Models\Message;

/**
 * How an agent run ended, ready to be recorded: its commit (a building run) or its spec draft (a
 * planning run), and what the stream produced.
 */
final readonly class AnswerOutcomeData
{
    public function __construct(
        public Message $request,
        public Message $answer,
        public AgentRunResultData $run,
        public ?string $commitSha = null,
        /** The HEAD before the commit, to undo the commit of a run stopped meanwhile; set with commitSha. */
        public ?string $headBefore = null,
        public ?string $specDraft = null,
    ) {}
}
