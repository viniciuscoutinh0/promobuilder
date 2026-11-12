<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppDataNotGranted extends AppException
{
    public static function for(string $kind, string $name): self
    {
        return new self("The project has no approved access to {$kind} \"{$name}\". The project owner requests it in PromoBuilder (Dados) and an admin approves it.");
    }

    public function status(): int
    {
        return 403;
    }

    public function errorCode(): string
    {
        return 'not_granted';
    }
}
