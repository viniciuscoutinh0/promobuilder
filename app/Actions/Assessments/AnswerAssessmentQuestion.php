<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Exceptions\Assessments\AssessmentBusy;
use App\Exceptions\Assessments\AssessmentFinished;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use Illuminate\Support\Facades\DB;

/**
 * The person's answer to the agent's question (an option or their own words), and the agent's next turn.
 */
final readonly class AnswerAssessmentQuestion
{
    public function __construct(private QueueAssessmentTurn $queueTurn) {}

    /**
     * @throws AssessmentBusy
     * @throws AssessmentFinished
     */
    public function handle(AiAssessment $assessment, string $text): AiAssessmentMessage
    {
        return DB::transaction(function () use ($assessment, $text): AiAssessmentMessage {
            // Two answers at once must not both pass the busy check.
            $assessment = AiAssessment::query()->lockForUpdate()->findOrFail($assessment->id);

            if ($assessment->isFinished()) {
                throw AssessmentFinished::for($assessment);
            }

            if ($assessment->messages()->answering()->exists()) {
                throw AssessmentBusy::for($assessment);
            }

            $assessment->messages()->create(['role' => MessageRole::User, 'status' => MessageStatus::Completed, 'content' => $text]);

            return $this->queueTurn->handle($assessment);
        });
    }
}
