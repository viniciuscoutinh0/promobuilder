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
    /**
     * @throws AssessmentBusy
     * @throws AssessmentFinished
     */
    public function handle(User $user, string $text): AiAssessmentMessage
    {
        $assessment = $user->aiAssessments()->latest('id')->first() ?? $user->aiAssessments()->create();

        if ($assessment->isFinished()) {
            throw AssessmentFinished::for($assessment);
        }

        if ($assessment->messages()->whereIn('status', MessageStatus::activeValues())->exists()) {
            throw AssessmentBusy::for($assessment);
        }

        $answer = DB::transaction(function () use ($assessment, $text): AiAssessmentMessage {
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
