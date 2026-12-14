<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Exceptions\Assessments\AssessmentConcluded;
use App\Models\AiAssessment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The person's open assessment, or a new one whose first question the agent starts asking. The
 * finished ones stay as history.
 */
final readonly class StartAssessment
{
    public function __construct(private QueueAssessmentTurn $queueTurn) {}

    /**
     * @throws AssessmentConcluded
     */
    public function handle(User $user): AiAssessment
    {
        return DB::transaction(function () use ($user): AiAssessment {
            // Two tabs starting at once must not both open an assessment.
            User::query()->lockForUpdate()->findOrFail($user->id);
            $latest = $user->latestAiAssessment()->first();

            if ($latest !== null && ! $latest->isFinished()) {
                return $latest;
            }

            // Done once: one that ended without a level, or without videos because the search failed, does not count.
            if ($user->aiAssessments()->whereNotNull('level')->where('videos', '!=', '[]')->exists()) {
                throw AssessmentConcluded::for($user);
            }

            $assessment = $user->aiAssessments()->create();
            $this->queueTurn->handle($assessment);

            return $assessment;
        });
    }
}
