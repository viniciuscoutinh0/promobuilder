<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Separate data per project: the preview is a sandbox, production belongs to the published app.
 */
enum AppEnvironment: string
{
    case Preview = 'preview';
    case Production = 'production';

    public function label(): string
    {
        return match ($this) {
            self::Preview => 'Preview',
            self::Production => 'Produção',
        };
    }
}
