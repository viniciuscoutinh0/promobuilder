<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How projects get a dataset or named query (ADR 0020), from its two admin flags: "Requer permissão"
 * (is_restricted) and "Uso global" (is_global). A restricted source is always global: an approval is
 * given to a person and counts in every project they own.
 */
enum SourceAccess: string
{
    case Approval = 'approval';
    case Free = 'free';
    case Open = 'open';

    public static function fromFlags(bool $restricted, bool $global): self
    {
        return match (true) {
            $restricted => self::Approval,
            $global => self::Open,
            default => self::Free,
        };
    }

    /**
     * @return array{is_restricted: bool, is_global: bool}
     */
    public function flags(): array
    {
        return ['is_restricted' => $this === self::Approval, 'is_global' => $this !== self::Free];
    }

    public function label(): string
    {
        return match ($this) {
            self::Approval => 'Com aprovação',
            self::Free => 'Livre',
            self::Open => 'Global',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Approval => 'zinc',
            self::Free => 'green',
            self::Open => 'sky',
        };
    }

    /** What the admin's choice does, said under the flags in the form. */
    public function description(): string
    {
        return match ($this) {
            self::Approval => 'O dono pede uma vez, um admin aprova, e vale em todos os projetos dele.',
            self::Free => 'O dono adiciona ao projeto quando quiser, sem pedir.',
            self::Open => 'Todos os projetos já podem usar, sem pedir. A IA recebe em todos os projetos.',
        };
    }
}
