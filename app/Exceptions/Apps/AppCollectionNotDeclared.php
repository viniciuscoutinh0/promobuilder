<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppCollectionNotDeclared extends AppException
{
    public static function named(string $name): self
    {
        return new self("Collection \"{$name}\" is not declared in app.config.json.");
    }

    public function status(): int
    {
        return 404;
    }

    public function errorCode(): string
    {
        return 'collection_not_declared';
    }
}
