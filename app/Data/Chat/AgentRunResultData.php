<?php

declare(strict_types=1);

namespace App\Data\Chat;

/**
 * What a finished agent run produced, as its answer stores it.
 */
final readonly class AgentRunResultData
{
    /**
     * @param  array<string, mixed>  $spent  What the run did and spent, as the answer's columns.
     * @param  list<QuestionData>|null  $questions  The round the run asked, if any.
     */
    public function __construct(
        public string $text,
        public array $spent,
        public bool $planning,
        public ?array $questions,
    ) {}
}
