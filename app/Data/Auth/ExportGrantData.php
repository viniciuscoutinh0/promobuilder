<?php

declare(strict_types=1);

namespace App\Data\Auth;

use App\Models\User;
use App\Models\Version;

/**
 * What an export token stands for: one person reading one published version of one deck (ADR 0016).
 */
final readonly class ExportGrantData
{
    public function __construct(
        public User $user,
        public Version $version,
    ) {}
}
