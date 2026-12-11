<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\RunAssessmentTurnJob;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;

/**
 * The agent's pending turn in an assessment, run by the queue. Called inside the caller's transaction.
 */
final readonly class QueueAssessmentTurn
{
    public function handle(AiAssessment $assessment): AiAssessmentMessage
    {
        $answer = $assessment->messages()->create(['role' => MessageRole::Assistant, 'status' => MessageStatus::Pending, 'content' => '']);
        RunAssessmentTurnJob::dispatch($answer->id)->afterCommit();

        return $answer;
    }
}
