<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why ReadOnlySql refused an admin-written query.
 */
enum SqlReadViolation
{
    case NotASelect;
    case SeveralStatements;
    case ForbiddenKeyword;
    case Unterminated;

    /**
     * Shown to the admin under the SQL field. $keyword is the refused word, for ForbiddenKeyword.
     */
    public function label(?string $keyword = null): string
    {
        return match ($this) {
            self::NotASelect => 'deve começar com SELECT ou WITH',
            self::SeveralStatements => 'apenas um comando é permitido',
            self::ForbiddenKeyword => "\"{$keyword}\" não é permitido",
            self::Unterminated => 'aspas, colchetes ou comentário sem fechamento',
        };
    }
}
