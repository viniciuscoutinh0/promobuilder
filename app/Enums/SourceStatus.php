<?php

declare(strict_types=1);

namespace App\Enums;

/** The admin filter on a dataset's or named query's `is_active` flag. */
enum SourceStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function isActive(): bool
    {
        return $this === self::Active;
    }
}
