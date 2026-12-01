<?php

declare(strict_types=1);

namespace App\Ai\Interview;

/**
 * One agent run's interview state (docs/design.md, "Entrevista e spec"; ADR 0005): whether the
 * agent may ask questions in this run and the round it asked. Once a round is asked, the run
 * stops before the next model step and the answer is stored with the questions.
 */
final class Interview
{
    /**
     * @var list<array{id: string, title: string, type: string, options: list<array{id: string, label: string, description: string, recommended: bool}>}>|null
     */
    private ?array $questions = null;

    /**
     * Rounds of questions a planning interview may ask.
     */
    public const int MAX_ROUNDS = 5;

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
     * @param  list<array{id: string, title: string, type: string, options: list<array{id: string, label: string, description: string, recommended: bool}>}>  $questions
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
     * @return list<array{id: string, title: string, type: string, options: list<array{id: string, label: string, description: string, recommended: bool}>}>|null
     */
    public function questions(): ?array
    {
        return $this->questions;
    }
}
