<?php

declare(strict_types=1);

namespace App\Exceptions\Publishing;

/**
 * The production database refused the migrations of the version being published.
 */
final class ProductionMigrationFailed extends PublishingException
{
    public static function because(string $reason): self
    {
        return new self("The production database could not be migrated: {$reason}");
    }
}
