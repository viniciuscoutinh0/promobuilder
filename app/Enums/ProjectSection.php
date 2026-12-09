<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A section of the project's Mais panel; the value is its slug in `?tab=mais&section=`.
 */
enum ProjectSection: string
{
    case Skills = 'habilidades';
    case CompanyData = 'dados';
    case Database = 'banco';
    case Emails = 'emails';
    case Roles = 'papeis';

    public function label(): string
    {
        return match ($this) {
            self::Database => 'Banco',
            self::Skills => 'Habilidades',
            self::CompanyData => 'Dados da empresa',
            self::Emails => 'E-mails',
            self::Roles => 'Papéis',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Database => 'circle-stack',
            self::Skills => 'sparkles',
            self::CompanyData => 'building-office-2',
            self::Emails => 'envelope',
            self::Roles => 'key',
        };
    }

    /**
     * Whether the section exists for a kind of project: a presentation sends no emails and has no
     * app roles (docs/design.md, "Modo apresentação").
     */
    public function serves(ProjectKind $kind): bool
    {
        return $kind === ProjectKind::App || ! in_array($this, [self::Emails, self::Roles], true);
    }
}
