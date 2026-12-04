<?php

declare(strict_types=1);

namespace App\Data\Chat;

use App\Ai\AgentRun;
use App\Ai\Interview\Interview;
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
        public AgentRun $run,
        public Interview $interview,
        /** The HEAD before the run committed, to undo the commit of a run stopped meanwhile. */
        public string $headBefore,
        public ?string $commitSha = null,
        public ?string $specDraft = null,
    ) {}
}
