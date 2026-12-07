<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What started a turn of the chat, for the admin's chat analysis: the kind of its request, grouped.
 */
enum TurnKind: string
{
    case Request = 'request';
    case Interview = 'interview';
    case Fix = 'fix';

    public function label(): string
    {
        return match ($this) {
            self::Request => 'Pedido',
            self::Interview => 'Entrevista',
            self::Fix => 'Correção',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Request => 'zinc',
            self::Interview => 'sky',
            self::Fix => 'amber',
        };
    }

    /**
     * @return list<string>
     */
    public function requestKinds(): array
    {
        return array_map(fn (MessageKind $kind): string => $kind->value, match ($this) {
            self::Request => [MessageKind::Prompt, MessageKind::BuildSpec],
            self::Interview => [MessageKind::Answers],
            self::Fix => [MessageKind::Autofix, MessageKind::RuntimeFix],
        });
    }

    public static function fromRequest(?MessageKind $kind): self
    {
        return match ($kind) {
            MessageKind::Answers => self::Interview,
            MessageKind::Autofix, MessageKind::RuntimeFix => self::Fix,
            default => self::Request,
        };
    }
}
