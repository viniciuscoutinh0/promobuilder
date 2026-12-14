<?php

declare(strict_types=1);

namespace App\Exceptions\Assessments;

use App\Models\User;

final class AssessmentConcluded extends AssessmentException
{
    public static function for(User $user): self
    {
        return new self("User [{$user->id}] already concluded an assessment: it is done once.");
    }
}
