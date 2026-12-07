<?php

declare(strict_types=1);

namespace App\Exceptions\Chat;

use App\Models\User;

final class NakanosExhausted extends ChatException
{
    public static function for(User $user): self
    {
        return new self("User [{$user->id}] has {$user->nakanos} nakanos.");
    }

    public function notice(): string
    {
        return 'Seus nakanos acabaram. Peça mais a um admin.';
    }

    public function isBlocking(): bool
    {
        return true;
    }
}
