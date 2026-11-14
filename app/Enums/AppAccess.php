<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who may open a project's published app.
 */
enum AppAccess: string
{
    /** Any user who signs in to the platform. */
    case Company = 'company';

    /** Owner, editors, and the users and groups chosen by the owner. */
    case Restricted = 'restricted';

    public function label(): string
    {
        return match ($this) {
            self::Company => 'Toda a empresa',
            self::Restricted => 'Pessoas e grupos escolhidos',
        };
    }
}
