<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Tools\AgentTool;
use App\Ai\Tools\FinishAssessment;
use App\Ai\Tools\SearchYoutube;
use App\Enums\AiLevel;
use App\Models\AiAssessment;
use App\Models\User;
use App\Services\Youtube\YoutubeClient;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Middleware\Stop;
use Laravel\Ai\Promptable;

/**
 * Talks with a person to measure their AI level and recommend videos, outside any project.
 */
#[MaxSteps(8)]
#[Timeout(120)]
final class AssessmentAgent implements Agent, Conversational, HasMiddleware, HasTools
{
    use Promptable;

    /**
     * @param  list<Message>  $history
     */
    public function __construct(
        private readonly AiAssessment $assessment,
        private readonly User $user,
        private readonly array $history,
        private readonly int $userMessages,
        private readonly int $maxUserMessages,
    ) {}

    public function instructions(): string
    {
        return view('ai.assessment-agent', [
            'name' => $this->user->name,
            'department' => $this->user->department,
            'jobTitle' => $this->user->job_title,
            'levels' => AiLevel::cases(),
            'userMessages' => $this->userMessages,
            'maxUserMessages' => $this->maxUserMessages,
            'finishAssessment' => FinishAssessment::NAME,
            'searchYoutube' => SearchYoutube::NAME,
            'maxSearches' => SearchYoutube::MAX_SEARCHES,
        ])->render();
    }

    /**
     * @return list<Message>
     */
    public function messages(): iterable
    {
        return $this->history;
    }

    /**
     * Finishing ends the run.
     */
    public function middleware(): array
    {
        return [Stop::when(fn (): bool => $this->assessment->isFinished())];
    }

    /**
     * @return list<AgentTool>
     */
    public function tools(): iterable
    {
        return [
            new SearchYoutube($this->assessment, app(YoutubeClient::class)),
            new FinishAssessment($this->assessment),
        ];
    }
}
