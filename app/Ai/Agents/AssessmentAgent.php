<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Tools\AskQuestion;
use App\Ai\Tools\FinishAssessment;
use App\Ai\Tools\SearchYoutube;
use App\Enums\AiLevel;
use App\Models\AiAssessment;
use App\Services\Youtube\YoutubeClient;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Middleware\Stop;
use Laravel\Ai\Promptable;

/**
 * Interviews a person to measure their AI level and recommend videos, outside any project: one
 * question with options per turn.
 */
#[MaxSteps(12)]
#[Timeout(180)]
final class AssessmentAgent implements Agent, Conversational, HasMiddleware, HasTools
{
    use Promptable;

    /**
     * @param  list<Message>  $history
     */
    public function __construct(
        private readonly AiAssessment $assessment,
        private readonly array $history,
    ) {
        $this->askQuestion = new AskQuestion;
    }

    private readonly AskQuestion $askQuestion;

    /**
     * The question this run asked, if any.
     *
     * @return array{question: string, options: list<string>}|null
     */
    public function askedQuestion(): ?array
    {
        return $this->askQuestion->asked;
    }

    public function instructions(): string
    {
        return view('ai.assessment-agent', [
            'name' => $this->assessment->user->name,
            'department' => $this->assessment->user->department,
            'jobTitle' => $this->assessment->user->job_title,
            'levels' => AiLevel::cases(),
            'userMessages' => $this->assessment->userMessages(),
            'maxUserMessages' => AiAssessment::MAX_USER_MESSAGES,
            'finishAssessment' => FinishAssessment::NAME,
            'askQuestion' => AskQuestion::NAME,
            'searchYoutube' => SearchYoutube::NAME,
            'maxSearches' => SearchYoutube::MAX_SEARCHES,
            'minVideos' => FinishAssessment::MIN_VIDEOS,
            'maxVideos' => FinishAssessment::MAX_VIDEOS,
        ])->render();
    }

    /**
     * @return list<Message>
     */
    public function messages(): iterable
    {
        return $this->history;
    }

    public function middleware(): array
    {
        return [Stop::when(fn (): bool => $this->assessment->isFinished() || $this->askQuestion->asked !== null)];
    }

    /**
     * @return list<Tool>
     */
    public function tools(): iterable
    {
        return [
            $this->askQuestion,
            new SearchYoutube($this->assessment, app(YoutubeClient::class)),
            new FinishAssessment($this->assessment),
        ];
    }
}
