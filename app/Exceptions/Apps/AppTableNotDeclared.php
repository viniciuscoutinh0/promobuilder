<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppTableNotDeclared extends AppException
{
    public static function named(string $table): self
    {
        return new self("Table \"{$table}\" is not declared in app.config.json.");
    }

    public function status(): int
    {
        return 404;
    }

    public function errorCode(): string
    {
        return 'table_not_declared';
    }
}
