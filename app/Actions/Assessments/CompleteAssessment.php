<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Enums\AiLevel;
use App\Models\AiAssessment;

/**
 * Ends an assessment with what it concluded. No level means it ended without a conclusion.
 */
final readonly class CompleteAssessment
{
    public function handle(AiAssessment $assessment, ?AiLevel $level, ?string $reason = null, ?string $interest = null): void
    {
        $assessment->update([
            'level' => $level,
            'reason' => $reason,
            'interest' => $interest,
            'finished_at' => now(),
        ]);
    }
}
