<?php

declare(strict_types=1);

namespace App\Exceptions\Evals;

use Throwable;

final class EvalProviderUnavailable extends EvalException
{
    /**
     * Out of credits, rate limited or overloaded: later cases would fail the same way and still
     * cost tokens, so the run stops.
     */
    public static function because(Throwable $previous): self
    {
        return new self('The model provider refused the request: '.$previous->getMessage(), previous: $previous);
    }
}
