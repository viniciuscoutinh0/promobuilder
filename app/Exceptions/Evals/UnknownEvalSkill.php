<?php

declare(strict_types=1);

namespace App\Exceptions\Evals;

final class UnknownEvalSkill extends EvalException
{
    public static function named(string $slug, string $skill): self
    {
        return new self("Eval case [{$slug}] turns on catalog skill [{$skill}], which does not exist or is turned off. Import or turn it on in Admin → Habilidades first.");
    }
}
