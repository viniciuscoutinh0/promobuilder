<?php

declare(strict_types=1);

namespace App\Actions\Evals;

use App\Actions\Nakanos\RecordNakanoTransaction;
use App\Enums\NakanoTransactionKind;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The account that owns eval projects and pays their nakanos, kept apart from real people's balances.
 */
final readonly class ResolveEvalUser
{
    public function __construct(private RecordNakanoTransaction $recordNakanos) {}

    /**
     * Filled back up before each run, so a run never runs out; the account cannot sign in (random
     * password, no Entra ID).
     */
    private const int NAKANOS = 1_000_000_000;

    public function handle(string $email): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], [
            'name' => 'Evals',
            'password' => Str::random(64),
            'can_create_projects' => true,
        ])->refresh();

        if ($user->nakanos < self::NAKANOS) {
            $this->recordNakanos->handle($user, self::NAKANOS - $user->nakanos, NakanoTransactionKind::TopUp, reason: 'Evals');
        }

        return $user;
    }
}
