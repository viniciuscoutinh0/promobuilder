<?php

declare(strict_types=1);

namespace App\Enums;

enum SqlReadViolation
{
    case NotASelect;
    case SeveralStatements;
    case ForbiddenKeyword;
    case Unterminated;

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
