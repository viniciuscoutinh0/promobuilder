<?php

declare(strict_types=1);

namespace App\Ai;

use App\Ai\Agents\CodeAgent;
use App\Ai\Interview\Interview;
use App\Data\Ai\AgentModelData;
use App\Data\Chat\AgentRunResultData;
use App\Events\GenerationUpdated;
use App\Models\Message;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamEvent;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolResult;

/**
 * What one answer's stream has produced so far: its text, its activity and the numbers stored on
 * the answer. Pushes the text and the current activity to the people watching as it goes.
 */
final class AgentRun
{
    private const int BROADCAST_EVERY_CHARS = 40;

    public string $text = '';

    public int $steps = 0;

    public int $toolCalls = 0;

    public int $cachedInputTokens = 0;

    public TextUsage $usage;

    public readonly ActivityLog $activity;

    private int $broadcastLength = 0;

    public string $model;

    public function __construct(
        private readonly Message $answer,
        private readonly CodeAgent $agent,
        public readonly AgentModelData $agentModel,
    ) {
        $this->model = $agentModel->model;
        $this->activity = new ActivityLog;
        $this->usage = new TextUsage;
        $agent->onStep(fn (TextUsage $usage) => $this->activity->step($usage));
    }

    public function record(StreamEvent $event): void
    {
        if ($event instanceof StreamEnd) {
            // Each step sends the whole context again: the cost driver of an answer.
            $this->steps += $event->steps->count();
            $this->toolCalls += $event->steps->sum(fn (Step $step): int => count($step->toolCalls));
            $this->cachedInputTokens += $event->usage->cacheReadInputTokens ?? 0;
        } elseif ($event instanceof StreamStart) {
            $this->model = $event->model;
        } elseif ($event instanceof ReasoningDelta) {
            $this->activity->thought($event->delta);
        } elseif ($event instanceof ToolResult) {
            $this->activity->toolResult($event->toolResult->id, $event->successful);
        } elseif ($event instanceof TextDelta) {
            $this->text .= $event->delta;
            $this->activity->text($event->delta);

            if (strlen($this->text) - $this->broadcastLength >= self::BROADCAST_EVERY_CHARS) {
                $this->broadcastLength = strlen($this->text);
                GenerationUpdated::send($this->answer, $this->text);
            }
        } elseif ($event instanceof ToolCall) {
            $label = $this->agent->activityLabel($event->toolCall->name, $event->toolCall->arguments);
            $this->activity->toolCall($event->toolCall->id, $event->toolCall->name, $label, $event->toolCall->arguments);
            GenerationUpdated::send($this->answer, $this->text, $label);
        }
    }

    public function finish(?string $text, ?TextUsage $usage): void
    {
        $this->text = trim($text ?? $this->text);
        $this->usage = $usage ?? new TextUsage;
    }

    /**
     * The finished run, as its answer stores it.
     */
    public function result(Interview $interview): AgentRunResultData
    {
        return new AgentRunResultData(
            text: $this->text,
            activity: $this->storedActivity(),
            model: $this->model,
            aiProviderId: $this->agentModel->aiProviderId,
            usage: $this->usage,
            steps: $this->steps,
            toolCalls: $this->toolCalls,
            cachedInputTokens: $this->cachedInputTokens,
            planning: $interview->policy->planning,
            questions: $interview->questions(),
        );
    }

    public function completedUsage(): TextUsage
    {
        return $this->agent->completedUsage();
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public function storedActivity(): ?array
    {
        return $this->activity->toolCount() > 0 ? $this->activity->entries() : null;
    }
}
