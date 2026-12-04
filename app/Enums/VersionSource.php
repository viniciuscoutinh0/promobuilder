<?php

declare(strict_types=1);

namespace App\Enums;

enum VersionSource: string
{
    case Template = 'template';
    case Chat = 'chat';
    case Manual = 'manual';
    case Visual = 'visual';
    case Autofix = 'autofix';
    case Restore = 'restore';

    public function label(): string
    {
        return match ($this) {
            self::Template => 'Projeto criado',
            self::Chat => 'Chat',
            self::Manual => 'Edição manual',
            self::Visual => 'Edição visual',
            self::Autofix => 'Correção automática',
            self::Restore => 'Restauração',
        };
    }

    /**
     * Written by the coding agent, which also repairs it when its build fails.
     */
    public function isByAgent(): bool
    {
        return in_array($this, self::byAgent(), true);
    }

    /**
     * @return list<self>
     */
    public static function byAgent(): array
    {
        return [self::Chat, self::Autofix];
    }
}
