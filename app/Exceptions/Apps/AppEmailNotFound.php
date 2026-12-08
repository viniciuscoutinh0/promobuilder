<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

use App\Services\Builder\BuilderContract;

final class AppEmailNotFound extends AppException
{
    public static function template(string $name): self
    {
        return new self("There is no email template \"{$name}\" in this version. Create ".BuilderContract::emailsDirectory()."/{$name}.html and .json, then build again.");
    }

    public static function send(string $id): self
    {
        return new self("There is no email {$id} in this app.");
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
