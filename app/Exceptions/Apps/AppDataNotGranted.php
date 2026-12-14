<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

use App\Enums\GrantableKind;
use App\Livewire\Projects\DataAccess;

final class AppDataNotGranted extends AppException
{
    public static function for(GrantableKind $kind, string $name): self
    {
        return new self("The project cannot use {$kind->sdkName()} \"{$name}\". The project owner adds it, or asks an admin for it, in Builder (\"".DataAccess::TITLE.'").');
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
