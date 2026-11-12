<?php

declare(strict_types=1);

namespace App\Exceptions\Builder;

final class BuildAlreadyRunning extends BuilderException
{
    public static function forProject(string $publicId): self
    {
        return new self("A build is already running for project [{$publicId}].");
    }
}
