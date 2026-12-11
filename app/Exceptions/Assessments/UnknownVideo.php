<?php

declare(strict_types=1);

namespace App\Exceptions\Assessments;

final class UnknownVideo extends AssessmentException
{
    public static function withId(string $id): self
    {
        return new self("Video [{$id}] did not come from a search of this assessment.");
    }
}
