<?php

declare(strict_types=1);

namespace App\Ai;

use App\Ai\Agents\CodeAgent;
use App\Ai\Interview\Interview;
use App\Data\Ai\AgentModelData;
use App\Data\Chat\AgentRunResultData;
use App\Events\GenerationUpdated;
use App\Models\Message;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\StreamEvent;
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

    private readonly ActivityLog $activity;

    private int $broadcastLength = 0;

    /** Each model call sends the whole context again: the cost driver of an answer. */
    private int $steps = 0;

    private int $toolCalls = 0;

    /**
     * Token usage of the model calls finished so far, counted as each ends: the stream reports usage
     * only at its end, so this is also what a stopped or failed answer spent (docs/design.md,
     * "Cancelar respostas e aprovar a spec").
     */
    private TextUsage $usage;

    public function __construct(
        private readonly Message $answer,
        private readonly CodeAgent $agent,
        private readonly AgentModelData $agentModel,
    ) {
        $this->activity = new ActivityLog;
        $this->usage = new TextUsage;
        $agent->onStep(function (StepResponse $step): void {
            $this->steps++;
            $this->toolCalls += count($step->toolCalls);
            $this->usage = $this->usage->add($step->usage);
            $this->activity->step($step->usage);
        });
    }

    public function record(StreamEvent $event): void
    {
        if ($event instanceof ReasoningDelta) {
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

    public function finish(?string $text): void
    {
        $this->text = trim($text ?? $this->text);
    }

    /**
     * The finished run, as its answer stores it.
     */
    public function result(Interview $interview): AgentRunResultData
    {
        return new AgentRunResultData(
            text: $this->text,
            spent: $this->spent(),
            planning: $interview->policy->planning,
            questions: $interview->questions(),
        );
    }

    public function usage(): TextUsage
    {
        return $this->usage;
    }

    /**
     * What the run did and spent, as its answer's columns.
     *
     * @return array<string, mixed>
     */
    public function spent(): array
    {
        $usage = $this->usage;

        return [
            'activity' => $this->activity->toolCount() > 0 ? $this->activity->entries() : null,
            // The configured name, which prices it: providers report dated snapshot names.
            'model' => $this->agentModel->model,
            'ai_provider_id' => $this->agentModel->aiProviderId,
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'cached_input_tokens' => $usage->cacheReadInputTokens,
            'cache_write_tokens' => $usage->cacheWriteInputTokens,
            'reasoning_tokens' => $usage->reasoningTokens,
            'steps' => $this->steps,
            'tool_calls' => $this->toolCalls,
        ];
    }
}
