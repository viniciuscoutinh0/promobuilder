<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A change of what production serves, repeated once the publisher confirms it may remove production data.
 */
enum PublicationChange: string
{
    case Publish = 'publish';
    case Rollback = 'rollback';
}
