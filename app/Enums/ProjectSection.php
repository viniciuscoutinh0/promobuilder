<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A section of the project's Mais panel; the value is its slug in `?tab=mais&section=`.
 */
enum ProjectSection: string
{
    case Analytics = 'analises';
    case Skills = 'habilidades';
    case CompanyData = 'dados';
    case Database = 'banco';
    case Emails = 'emails';
    case Roles = 'papeis';
    case Schedules = 'agendamento';
    case Routines = 'rotinas';

    public function label(): string
    {
        return match ($this) {
            self::Analytics => 'Análises',
            self::Database => 'Banco',
            self::Skills => 'Habilidades',
            self::CompanyData => 'Dados da empresa',
            self::Emails => 'E-mails',
            self::Roles => 'Papéis',
            self::Schedules => 'Agendamento',
            self::Routines => 'Rotinas',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Analytics => 'chart-bar',
            self::Database => 'circle-stack',
            self::Skills => 'sparkles',
            self::CompanyData => 'building-office-2',
            self::Emails => 'envelope',
            self::Roles => 'key',
            self::Schedules => 'calendar-days',
            self::Routines => 'clock',
        };
    }
}
