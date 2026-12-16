<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The platform skills the coding agent's instructions name (ADR 0001). Each value is a folder of
 * resources/agent-skills; the other shipped skills are only listed, by their own descriptions.
 */
enum PlatformSkill: string
{
    case Planning = 'planning';
    case DesignSystem = 'design-system';
    case Testing = 'testing';
    case SqliteData = 'sqlite-data';
    case CompanyDatasets = 'company-datasets';
    case Permissions = 'permissions';
    case DeckLayouts = 'deck-layouts';
    case DeckData = 'deck-data';
    case Routines = 'routines';

    /** Listed only while the project's emails are on (ADR 0012). */
    case Email = 'email';
}
