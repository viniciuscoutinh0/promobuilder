<?php

declare(strict_types=1);

namespace App\Enums;

enum AppDataAuditAction: string
{
    case Insert = 'insert';
    case Update = 'update';
    case Delete = 'delete';
    case Restore = 'restore';
    case View = 'view';
    case Export = 'export';
    case Download = 'download';
    case Limit = 'limit';

    public function label(): string
    {
        return match ($this) {
            self::Insert => 'Adicionou linha',
            self::Update => 'Editou linha',
            self::Delete => 'Excluiu linha',
            self::Restore => 'Restaurou backup',
            self::View => 'Viu os dados',
            self::Export => 'Exportou CSV',
            self::Download => 'Baixou o banco',
            self::Limit => 'Mudou o limite',
        };
    }
}
