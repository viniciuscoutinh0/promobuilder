<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppRowNotFound extends AppException
{
    public static function in(string $table, int $id): self
    {
        return new self("Row {$id} of \"{$table}\" was not found.");
    }

    public function status(): int
    {
        return 404;
    }

    public function errorCode(): string
    {
        return 'not_found';
    }
}
