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

    /**
     * The host that serves this environment: the preview, or the published app.
     */
    public function host(): HostKind
    {
        return match ($this) {
            self::Preview => HostKind::Preview,
            self::Production => HostKind::App,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Preview => 'Preview',
            self::Production => 'Produção',
        };
    }
}
