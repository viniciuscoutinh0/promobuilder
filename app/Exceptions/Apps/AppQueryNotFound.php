<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppQueryNotFound extends AppException
{
    public static function named(string $query): self
    {
        return new self("Query \"{$query}\" does not exist in db/queries of this version.");
    }

    public function status(): int
    {
        return 404;
    }

    public function errorCode(): string
    {
        return 'query_not_found';
    }
}
