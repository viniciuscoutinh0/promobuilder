<?php

declare(strict_types=1);

namespace App\Exceptions\Assessments;

use App\Models\AiAssessment;

final class NothingToRetry extends AssessmentException
{
    public static function for(AiAssessment $assessment): self
    {
        return new self("Assessment [{$assessment->id}] has no failed turn to run again.");
    }
}
