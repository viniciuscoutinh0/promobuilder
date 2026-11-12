<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who sees the records of an app collection, declared in app.config.json.
 */
enum CollectionAccess: string
{
    /** Every user of the app reads and writes every record. */
    case Shared = 'shared';

    /** Each user reads and writes only the records they created. */
    case PerUser = 'per-user';
}
