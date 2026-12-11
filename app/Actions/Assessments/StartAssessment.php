<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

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

    public function handle(User $user): AiAssessment
    {
        $latest = $user->latestAiAssessment()->first();

        if ($latest !== null && ! $latest->isFinished()) {
            return $latest;
        }

        return DB::transaction(function () use ($user): AiAssessment {
            $assessment = $user->aiAssessments()->create();
            $this->queueTurn->handle($assessment);

            return $assessment;
        });
    }
}
