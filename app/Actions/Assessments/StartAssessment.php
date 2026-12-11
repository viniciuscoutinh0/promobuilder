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
        $latest = $user->aiAssessments()->latest('id')->first();

        if ($latest !== null && ! $latest->isFinished()) {
            return $latest;
        }

        return $user->aiAssessments()->create();
    }
}
