<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppRecordNotFound extends AppException
{
    public static function withId(string $collection, string $id): self
    {
        return new self("Record \"{$id}\" not found in collection \"{$collection}\".");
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
