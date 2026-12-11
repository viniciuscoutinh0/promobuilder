<?php

declare(strict_types=1);

namespace App\Exceptions\Decks;

use RuntimeException;

/**
 * A try ran out of mailing time after sending to someone: a new job sends to the rest, so a large
 * audience never hits the job's time limit (ADR 0017).
 */
final class DeliveryUnfinished extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The delivery ran out of time with recipients left.');
    }
}
