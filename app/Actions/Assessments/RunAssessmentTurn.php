<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Ai\Agents\AssessmentAgent;
use App\Enums\AgentModelRole;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Events\AssessmentUpdated;
use App\Exceptions\Ai\AiNotConfigured;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use App\Services\Ai\AgentModels;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Streaming\Events\TextDelta;
use Throwable;

/**
 * Answers the person's last message of an assessment, streaming the text to them. Free: the
 * assessment spends no nakanos.
 */
final readonly class RunAssessmentTurn
{
    public const int MAX_USER_MESSAGES = 10;

    private const int BROADCAST_EVERY_CHARS = 40;

    public const string FAILED_TEXT = 'Não consegui responder agora. Envie a mensagem de novo.';

    public function __construct(private AgentModels $agentModels, private CompleteAssessment $complete) {}

    public function handle(AiAssessmentMessage $answer): void
    {
        // Only a queued answer starts: a job run twice does nothing the second time.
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
        } catch (AiNotConfigured $exception) {
            report($exception);
            $this->end($answer, $assessment, MessageStatus::Failed, self::FAILED_TEXT);

            return;
        } catch (Throwable $exception) {
            $this->end($answer, $assessment, MessageStatus::Failed, self::FAILED_TEXT);

            throw $exception;
        }

        // The last allowed message ends the assessment even without a conclusion.
        if (! $assessment->isFinished() && $this->userMessages($assessment) >= self::MAX_USER_MESSAGES) {
            $this->complete->handle($assessment, null);
        }

        $this->end($answer, $assessment, MessageStatus::Completed, $text);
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
        $history = $earlier
            ->map(fn (AiAssessmentMessage $message): UserMessage|AssistantMessage => $message->role === MessageRole::User
                ? new UserMessage($message->content)
                : new AssistantMessage($message->content))
            ->values()
            ->all();

        $agent = new AssessmentAgent($assessment, $assessment->user, $history, $this->userMessages($assessment), self::MAX_USER_MESSAGES);
        $response = $agent->stream((string) $prompt?->content, provider: $agentModel->provider, model: $agentModel->model);

        $text = '';
        $sent = 0;
        foreach ($response as $event) {
            if ($event instanceof TextDelta) {
                $text .= $event->delta;

                if (strlen($text) - $sent >= self::BROADCAST_EVERY_CHARS) {
                    $sent = strlen($text);
                    AssessmentUpdated::send($answer, $assessment->user_id, $text);
                }
            }
        }

        return trim($response->text ?? $text);
    }

    private function userMessages(AiAssessment $assessment): int
    {
        return $assessment->messages()->where('role', MessageRole::User->value)->count();
    }

    private function end(AiAssessmentMessage $answer, AiAssessment $assessment, MessageStatus $status, string $text): void
    {
        $answer->update(['status' => $status, 'content' => $text]);
        AssessmentUpdated::send($answer, $assessment->user_id);
    }
}
