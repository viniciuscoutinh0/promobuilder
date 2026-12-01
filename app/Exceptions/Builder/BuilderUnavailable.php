<?php

declare(strict_types=1);

namespace App\Exceptions\Builder;

use Throwable;

final class BuilderUnavailable extends BuilderException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self("Builder unavailable: {$reason}", previous: $previous);
    }
}
