<?php

declare(strict_types=1);

namespace App\Ai\Interview;

use App\Data\Chat\InterviewData;
use App\Data\Chat\QuestionData;

/**
 * One agent run's interview (docs/design.md, "Entrevista e spec"; ADR 0005): what the run may ask
 * and the round it asked. Once a round is asked, the run stops before the next model step and the
 * answer is stored with the questions.
 */
final class Interview
{
    /**
     * @var list<QuestionData>|null
     */
    private ?array $questions = null;

    public function __construct(public readonly InterviewData $policy) {}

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
