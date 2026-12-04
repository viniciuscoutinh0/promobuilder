<?php

declare(strict_types=1);

namespace App\Exceptions\Chat;

use App\Models\User;

final class DailyQuotaExceeded extends ChatException
{
    public static function for(User $user, int $used, int $limit): self
    {
        return new self("User [{$user->id}] used {$used} of {$limit} tokens today.");
    }

    public function notice(): string
    {
        return 'Você atingiu o limite diário de uso da IA. Tente amanhã ou peça ao administrador para aumentar o seu limite.';
    }

    public function isBlocking(): bool
    {
        return true;
    }
}
