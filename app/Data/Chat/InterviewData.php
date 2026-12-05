<?php

declare(strict_types=1);

namespace App\Data\Chat;

/**
 * What the agent may ask while answering one request (docs/design.md, "Entrevista e spec"; ADR 0005),
 * and the limits of every interview.
 */
final readonly class InterviewData
{
    public const int MAX_ROUNDS = 5;

    public const int MAX_QUESTIONS = 4;

    public const int MIN_OPTIONS = 2;

    public const int MAX_OPTIONS = 4;

    /**
     * @param  bool  $allowed  The agent may ask a round in this run.
     * @param  bool  $planning  Planning mode: interview, then write SPEC.md and no other file.
     * @param  int  $round  Number the next round would have in this interview.
     */
    public function __construct(
        public bool $allowed,
        public bool $planning = false,
        public int $round = 1,
    ) {}
}
