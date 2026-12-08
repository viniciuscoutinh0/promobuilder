<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MailSettings;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The row exists from its migration: tests change it through MailSettings::current().
 *
 * @extends Factory<MailSettings>
 */
final class MailSettingsFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mail_provider_id' => null,
            'extra_domains' => [],
            'daily_limit' => 500,
            'per_minute_limit' => 10,
        ];
    }
}
