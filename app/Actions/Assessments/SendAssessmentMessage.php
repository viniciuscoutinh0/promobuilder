<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Exceptions\Assessments\AssessmentBusy;
use App\Exceptions\Assessments\AssessmentFinished;
use App\Jobs\RunAssessmentTurnJob;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A person's message in their latest assessment, opening one if they have none, and its queued answer.
 */
final readonly class SendAssessmentMessage
{
    /** Longer than the job's timeout: an answer still active by then is dead. */
    public const int STALE_AFTER_MINUTES = 10;

    /**
     * @throws AssessmentBusy
     * @throws AssessmentFinished
     */
    public function handle(User $user, string $text): AiAssessmentMessage
    {
        $assessment = $user->aiAssessments()->latest('id')->first() ?? $user->aiAssessments()->create();

        $answer = DB::transaction(function () use ($assessment, $text): AiAssessmentMessage {
            // Two sends at once must not both pass the busy check.
            $assessment = AiAssessment::query()->lockForUpdate()->findOrFail($assessment->id);

            if ($assessment->isFinished()) {
                throw AssessmentFinished::for($assessment);
            }

            // An answer whose job died would lock the chat for good.
            $assessment->messages()
                ->whereIn('status', MessageStatus::activeValues())
                ->where('updated_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES))
                ->update(['status' => MessageStatus::Failed->value, 'content' => RunAssessmentTurn::FAILED_TEXT]);

            if ($assessment->messages()->whereIn('status', MessageStatus::activeValues())->exists()) {
                throw AssessmentBusy::for($assessment);
            }

            $this->add($assessment, MessageRole::User, MessageStatus::Completed, $text);

            return $this->add($assessment, MessageRole::Assistant, MessageStatus::Pending, '');
        });

        RunAssessmentTurnJob::dispatch($answer->id)->afterCommit();

        return $answer;
    }

    private function add(AiAssessment $assessment, MessageRole $role, MessageStatus $status, string $content): AiAssessmentMessage
    {
        return $assessment->messages()->create(['role' => $role, 'status' => $status, 'content' => $content]);
    }
}
