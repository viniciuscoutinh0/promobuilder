<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Assessments\RunAssessmentTurn;
use App\Enums\MessageStatus;
use App\Events\AssessmentUpdated;
use App\Models\AiAssessmentMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One answer of an assessment. Not retried: the person sends the message again instead.
 */
final class RunAssessmentTurnJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $answerId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [];
    }

    public function handle(RunAssessmentTurn $action): void
    {
        $answer = AiAssessmentMessage::query()->find($this->answerId);

        if ($answer !== null) {
            $action->handle($answer);
        }
    }

    public function failed(Throwable $exception): void
    {
        $answer = AiAssessmentMessage::query()->with('assessment')->find($this->answerId);

        if ($answer !== null && ! $answer->status->isFinal()) {
            $answer->update(['status' => MessageStatus::Failed]);
            AssessmentUpdated::send($answer->assessment, $answer);
        }
    }
}
