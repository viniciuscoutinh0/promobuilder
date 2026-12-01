<?php

declare(strict_types=1);

namespace App\Exceptions\Evals;

final class InvalidEvalCase extends EvalException
{
    public static function for(string $slug, string $reason): self
    {
        return new self("Eval case [{$slug}] is invalid: {$reason}");
    }

    public static function missing(string $slug): self
    {
        return new self("Eval case [{$slug}] does not exist.");
    }
}
