<?php

declare(strict_types=1);

namespace App\Actions\Nakanos;

use App\Exceptions\Chat\NakanosExhausted;
use App\Models\User;

/**
 * A new request needs a balance above zero; what it then spends may take the balance below (ADR 0010).
 */
final readonly class EnsureNakanos
{
    /**
     * @throws NakanosExhausted
     */
    public function handle(User $user): void
    {
        if (! $user->hasNakanos()) {
            throw NakanosExhausted::for($user);
        }
    }
}
