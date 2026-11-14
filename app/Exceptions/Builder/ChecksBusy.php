<?php

declare(strict_types=1);

namespace App\Exceptions\Builder;

final class ChecksBusy extends BuilderException
{
    public static function forProject(string $publicId): self
    {
        return new self("The checker is busy; checks of project [{$publicId}] did not run.");
    }
}
