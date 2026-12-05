<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

use App\Enums\GrantableKind;
use App\Livewire\Projects\DataAccess;

final class AppDataNotGranted extends AppException
{
    public static function for(GrantableKind $kind, string $name): self
    {
        return new self("The project has no approved access to {$kind->sdkName()} \"{$name}\". The project owner requests it in PromoBuilder (\"".DataAccess::TITLE.'") and an admin approves it.');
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
