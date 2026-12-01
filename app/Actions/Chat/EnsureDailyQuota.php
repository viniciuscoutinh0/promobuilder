<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Models\User;
use App\Queries\Usage\TokensUsedTodayQuery;

/**
 * Stops a request when the person spent their AI tokens of the day.
 */
final readonly class EnsureDailyQuota
{
    public function __construct(private TokensUsedTodayQuery $tokensUsedToday) {}

    /**
     * @throws DailyQuotaExceeded
     */
    public function handle(User $user): void
    {
        $limit = $user->daily_token_limit ?? (int) config('promobuilder.default_daily_token_limit');
        $used = $this->tokensUsedToday->handle($user);

        if ($used >= $limit) {
            throw DailyQuotaExceeded::for($user, $used, $limit);
        }
    }
}
