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
    case Spec = 'spec';

    public function label(): string
    {
        return match ($this) {
            self::Template => 'Projeto criado',
            self::Chat => 'Chat',
            self::Manual => 'Edição manual',
            self::Visual => 'Edição visual',
            self::Autofix => 'Correção automática',
            self::Restore => 'Restauração',
            self::Spec => 'Spec aprovada',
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
     * Changed by a person, so the agent is told to read the files again before its next change.
     * The template is neither: it is the starting point the agent works from.
     */
    public function isHandEdit(): bool
    {
        return $this !== self::Template && ! $this->isByAgent();
    }

    /**
     * @return list<self>
     */
    public static function byAgent(): array
    {
        return [self::Chat, self::Autofix];
    }
}
