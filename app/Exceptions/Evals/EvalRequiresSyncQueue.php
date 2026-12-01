<?php

declare(strict_types=1);

namespace App\Exceptions\Evals;

final class EvalRequiresSyncQueue extends EvalException
{
    public static function using(string $connection): self
    {
        return new self("Evals run generations, builds and auto-fixes inline, but the queue connection is [{$connection}]. Run with QUEUE_CONNECTION=sync.");
    }
}
