<?php

declare(strict_types=1);

namespace App\Queries\Usage;

use App\Models\TokenUsage;
use App\Models\User;

final readonly class TokensUsedTodayQuery
{
    public function handle(User $user): int
    {
        $usage = TokenUsage::query()
            ->where('user_id', $user->id)
            ->whereDate('date', now()->toDateString())
            ->first(['input_tokens', 'output_tokens']);

        return $usage === null ? 0 : $usage->input_tokens + $usage->output_tokens;
    }
}
