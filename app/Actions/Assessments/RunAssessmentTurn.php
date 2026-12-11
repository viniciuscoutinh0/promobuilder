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
 * The agent's next turn of an assessment, streamed to the person: the next question, or the end.
 * Free: the assessment spends no nakanos.
 */
final readonly class RunAssessmentTurn
{
    private const int BROADCAST_EVERY_CHARS = 40;

    /** What the agent gets for the first turn, before the person has answered anything. */
    private const string KICKOFF = 'Start the interview.';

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
            [$text, $question] = $this->reply($assessment, $answer->refresh());
        } catch (Throwable $exception) {
            $this->end($assessment, $answer, ['status' => MessageStatus::Failed, 'content' => '']);

            throw $exception;
        }

        if (! $assessment->isFinished() && $assessment->userMessages() >= AiAssessment::MAX_USER_MESSAGES) {
            // Ends without a conclusion: the page offers to redo it.
            $assessment->update(['finished_at' => now()]);
        }

        $this->end($assessment, $answer, [
            'status' => MessageStatus::Completed,
            'content' => trim($text."\n\n".($question['question'] ?? '')),
            'options' => $question['options'] ?? null,
        ]);
    }

    /**
     * @return array{string, array{question: string, options: list<string>}|null} the text and the question asked
     */
    private function reply(AiAssessment $assessment, AiAssessmentMessage $answer): array
    {
        $agentModel = $this->agentModels->for(AgentModelRole::Onboarding);
        $earlier = $assessment->messages()
            ->where('id', '<', $answer->id)
            ->where('status', MessageStatus::Completed->value)
            ->orderBy('id')
            ->get();
        $prompt = $earlier->pop();

        if ($prompt !== null && $prompt->role !== MessageRole::User) {
            throw new LogicException("Answer [{$answer->id}] does not follow an answer of the person.");
        }

        // The conversation starts with the person, as some providers require: the kickoff stands in for them.
        $history = $prompt === null ? [] : [new UserMessage(self::KICKOFF)];
        $history = [...$history, ...$earlier
            ->map(fn (AiAssessmentMessage $message): UserMessage|AssistantMessage => $message->role === MessageRole::User
                ? new UserMessage($message->content)
                : new AssistantMessage($message->content))
            ->values()
            ->all()];

        $agent = new AssessmentAgent($assessment, $history);
        $response = $agent->stream($prompt->content ?? self::KICKOFF, provider: $agentModel->provider, model: $agentModel->model);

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

        return [trim($response->text ?? $text), $agent->askedQuestion()];
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function end(AiAssessment $assessment, AiAssessmentMessage $answer, array $columns): void
    {
        $answer->update($columns);
        AssessmentUpdated::send($assessment, $answer);
    }
}
