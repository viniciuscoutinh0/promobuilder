<?php

declare(strict_types=1);

namespace App\Exceptions\Evals;

final class UnknownEvalDataset extends EvalException
{
    public static function named(string $slug, string $dataset): self
    {
        return new self("Eval case [{$slug}] uses dataset [{$dataset}], which does not exist.");
    }
}
