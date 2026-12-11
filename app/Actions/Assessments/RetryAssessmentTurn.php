<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Enums\MessageStatus;
use App\Exceptions\Assessments\AssessmentBusy;
use App\Exceptions\Assessments\AssessmentFinished;
use App\Exceptions\Assessments\NothingToRetry;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use Illuminate\Support\Facades\DB;

/**
 * Runs again the agent's turn that failed or whose job died: without it the person has no question to answer.
 */
final readonly class RetryAssessmentTurn
{
    public function __construct(private QueueAssessmentTurn $queueTurn) {}

    /**
     * @throws AssessmentBusy
     * @throws AssessmentFinished
     * @throws NothingToRetry
     */
    public function handle(AiAssessment $assessment): AiAssessmentMessage
    {
        return DB::transaction(function () use ($assessment): AiAssessmentMessage {
            $assessment = AiAssessment::query()->lockForUpdate()->findOrFail($assessment->id);

            if ($assessment->isFinished()) {
                throw AssessmentFinished::for($assessment);
            }

            if ($assessment->messages()->answering()->exists()) {
                throw AssessmentBusy::for($assessment);
            }

            $assessment->messages()->stale()->update(['status' => MessageStatus::Failed->value]);

            if ($assessment->messages()->where('status', MessageStatus::Failed->value)->delete() === 0) {
                throw NothingToRetry::for($assessment);
            }

            return $this->queueTurn->handle($assessment);
        });
    }
}
