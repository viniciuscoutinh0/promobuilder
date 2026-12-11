<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Ai\Agents\AssessmentAgent;
use App\Enums\AgentModelRole;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Events\AssessmentUpdated;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use App\Services\Ai\AgentModels;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Streaming\Events\TextDelta;
use LogicException;
use Throwable;

/**
 * Answers the person's last message of an assessment, streaming the text to them. Free: the
 * assessment spends no nakanos.
 */
final readonly class RunAssessmentTurn
{
    private const int BROADCAST_EVERY_CHARS = 40;

    public function __construct(private AgentModels $agentModels) {}

    public function handle(AiAssessmentMessage $answer): void
    {
        // A job run twice does nothing the second time.
        $started = AiAssessmentMessage::query()
            ->whereKey($answer->id)
            ->where('status', MessageStatus::Pending->value)
            ->update(['status' => MessageStatus::Running->value]);

        if ($started === 0) {
            return;
        }

        $assessment = $answer->assessment()->with('user')->firstOrFail();

        try {
            $text = $this->reply($assessment, $answer->refresh());
        } catch (Throwable $exception) {
            $this->end($assessment, $answer, MessageStatus::Failed, '');

            throw $exception;
        }

        if (! $assessment->isFinished() && $assessment->userMessages() >= AiAssessment::MAX_USER_MESSAGES) {
            // Ends without a conclusion: the page offers to redo it.
            $assessment->update(['finished_at' => now()]);
        }

        $this->end($assessment, $answer, MessageStatus::Completed, $text);
    }

    private function reply(AiAssessment $assessment, AiAssessmentMessage $answer): string
    {
        $agentModel = $this->agentModels->for(AgentModelRole::Onboarding);
        $earlier = $assessment->messages()
            ->where('id', '<', $answer->id)
            ->where('status', MessageStatus::Completed->value)
            ->orderBy('id')
            ->get();
        $prompt = $earlier->pop();

        if ($prompt?->role !== MessageRole::User) {
            throw new LogicException("Answer [{$answer->id}] does not follow a message of the person.");
        }

        $history = $earlier
            ->map(fn (AiAssessmentMessage $message): UserMessage|AssistantMessage => $message->role === MessageRole::User
                ? new UserMessage($message->content)
                : new AssistantMessage($message->content))
            ->values()
            ->all();

        $response = (new AssessmentAgent($assessment, $history))
            ->stream($prompt->content, provider: $agentModel->provider, model: $agentModel->model);

        $text = '';
        $sent = 0;
        foreach ($response as $event) {
            if ($event instanceof TextDelta) {
                $text .= $event->delta;

                if (strlen($text) - $sent >= self::BROADCAST_EVERY_CHARS) {
                    $sent = strlen($text);
                    AssessmentUpdated::send($assessment, $answer, $text);
                }
            }
        }

        return trim($response->text ?? $text);
    }

    private function end(AiAssessment $assessment, AiAssessmentMessage $answer, MessageStatus $status, string $text): void
    {
        $answer->update(['status' => $status, 'content' => $text]);
        AssessmentUpdated::send($assessment, $answer);
    }
}
