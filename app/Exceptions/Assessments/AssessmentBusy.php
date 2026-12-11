<?php

declare(strict_types=1);

namespace App\Exceptions\Assessments;

use App\Models\AiAssessment;

final class AssessmentBusy extends AssessmentException
{
    public static function for(AiAssessment $assessment): self
    {
        return new self("Assessment [{$assessment->id}] is still answering the last message.");
    }
}
