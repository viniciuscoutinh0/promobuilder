<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who provides a skill the agent can follow (ADR 0008): the company's catalog or the platform.
 */
enum SkillOrigin
{
    case Catalog;
    case Platform;

    public function label(): string
    {
        return match ($this) {
            self::Catalog => 'Da Promofarma',
            self::Platform => 'Da plataforma',
        };
    }
}
