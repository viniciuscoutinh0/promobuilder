<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who reads and writes the rows of an app table through the SDK (app.config.json "tables").
 */
enum TableAccess: string
{
    /** Every user of the app reads and writes every row. */
    case Shared = 'shared';

    /** Each user reads and writes only the rows they created (owner_id). */
    case PerUser = 'per-user';

    /** The app only reads; rows come from migrations. */
    case ReadOnly = 'read-only';

    public function allowsWrites(): bool
    {
        return $this !== self::ReadOnly;
    }
}
