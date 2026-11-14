<?php

declare(strict_types=1);

namespace App\Data\Publishing;

/**
 * Session on a published app's host, and the page of the app the user was trying to open.
 */
final readonly class AppSessionData
{
    public function __construct(
        public string $token,
        public string $path,
    ) {}
}
