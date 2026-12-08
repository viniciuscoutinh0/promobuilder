<?php

declare(strict_types=1);

namespace App\Actions\Admin\Mail;

use App\Models\MailSettings;
use App\Models\User;

/**
 * The extra domains the apps may send to and their limits (ADR 0012).
 */
final readonly class SaveMailSettings
{
    /**
     * @param  list<string>  $extraDomains
     */
    public function handle(array $extraDomains, int $dailyLimit, int $perMinuteLimit, User $by): MailSettings
    {
        $settings = MailSettings::current();
        $settings->update([
            'extra_domains' => array_values(array_unique(array_map(mb_strtolower(...), $extraDomains))),
            'daily_limit' => $dailyLimit,
            'per_minute_limit' => $perMinuteLimit,
            'updated_by' => $by->id,
        ]);

        return $settings;
    }
}
