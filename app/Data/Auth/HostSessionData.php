<?php

declare(strict_types=1);

namespace App\Data\Auth;

/**
 * Session on a preview or app host, and the page of the host the user was trying to open.
 */
final readonly class HostSessionData
{
    public function __construct(
        public string $token,
        public string $path,
    ) {}
}
