<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Models\AiAssessment;
use App\Models\User;

/**
 * The person's open assessment, or a new one: the finished ones stay as history.
 */
final readonly class StartAssessment
{
    public function handle(User $user): AiAssessment
    {
        $latest = $user->latestAiAssessment()->first();

        return $latest !== null && ! $latest->isFinished() ? $latest : $user->aiAssessments()->create();
    }
}
