<?php

declare(strict_types=1);

namespace App\Actions\Evals;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * The account that owns eval projects and pays their nakanos, kept apart from real people's balances.
 */
final readonly class ResolveEvalUser
{
    /**
     * Never runs out over eval runs; the account cannot sign in (random password, no Entra ID).
     */
    private const int NAKANOS = 1_000_000_000;

    public function handle(string $email): User
    {
        return User::query()->firstOrCreate(['email' => $email], [
            'name' => 'Evals',
            'password' => Str::random(64),
            'can_create_projects' => true,
            'nakanos' => self::NAKANOS,
        ]);
    }
}
