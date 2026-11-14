<?php

declare(strict_types=1);

namespace App\Actions\Evals;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * The account that owns eval projects and pays their tokens, kept apart from real people's quota.
 */
final readonly class ResolveEvalUser
{
    /**
     * High enough for a full eval run; the account cannot sign in (random password, no Entra ID).
     */
    private const int DAILY_TOKEN_LIMIT = 1_000_000_000;

    public function handle(string $email): User
    {
        return User::query()->firstOrCreate(['email' => $email], [
            'name' => 'Evals',
            'password' => Str::random(64),
            'can_create_projects' => true,
            'daily_token_limit' => self::DAILY_TOKEN_LIMIT,
        ]);
    }
}
