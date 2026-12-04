<?php

declare(strict_types=1);

namespace App\Ai\Interview;

use App\Data\Chat\QuestionData;

/**
 * One agent run's interview state (docs/design.md, "Entrevista e spec"; ADR 0005): whether the
 * agent may ask questions in this run and the round it asked. Once a round is asked, the run
 * stops before the next model step and the answer is stored with the questions.
 *
 * The limits of a round live here: the ask_questions tool and the agent's instructions read them.
 */
final class Interview
{
    public const int MAX_ROUNDS = 5;

    public const int MAX_QUESTIONS = 4;

    public const int MIN_OPTIONS = 2;

    public const int MAX_OPTIONS = 4;

    /**
     * @var list<QuestionData>|null
     */
    private ?array $questions = null;

    /**
     * @param  bool  $allowed  The agent may ask a round in this run.
     * @param  bool  $planning  Planning mode: interview, then write SPEC.md and no other file.
     * @param  int  $round  Number the next round would have in this interview.
     */
    public function __construct(
        public readonly bool $allowed,
        public readonly bool $planning = false,
        public readonly int $round = 1,
    ) {}

    /**
     * @param  list<QuestionData>  $questions
     */
    public function record(array $questions): void
    {
        $this->questions = $questions;
    }

    public function asked(): bool
    {
        return $this->questions !== null;
    }

    /**
     * @return list<QuestionData>|null
     */
    public function questions(): ?array
    {
        return $this->questions;
    }
}
