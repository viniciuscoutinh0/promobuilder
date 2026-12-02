<?php

declare(strict_types=1);

namespace App\Exceptions\Chat;

use App\Models\User;

final class DailyQuotaExceeded extends ChatException
{
    /**
     * What people see when it happens.
     */
    public const string NOTICE = 'Você atingiu o limite diário de uso da IA. Tente amanhã ou peça ao administrador para aumentar o seu limite.';

    public static function for(User $user, int $used, int $limit): self
    {
        return new self("User [{$user->id}] used {$used} of {$limit} tokens today.");
    }
}
