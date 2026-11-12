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
    case Import = 'import';

    public function label(): string
    {
        return match ($this) {
            self::Template => 'Projeto criado',
            self::Chat => 'Chat',
            self::Manual => 'Edição manual',
            self::Visual => 'Edição visual',
            self::Autofix => 'Correção automática',
            self::Restore => 'Restauração',
            self::Import => 'Importação',
        };
    }
}
