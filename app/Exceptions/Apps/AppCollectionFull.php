<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppCollectionFull extends AppException
{
    public static function reached(string $collection, int $limit): self
    {
        return new self("Collection \"{$collection}\" reached the limit of {$limit} records.");
    }

    public function status(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'collection_full';
    }
}
