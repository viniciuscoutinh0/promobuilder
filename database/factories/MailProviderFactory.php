<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MailDriver;
use App\Models\MailProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MailProvider>
 */
final class MailProviderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'driver' => MailDriver::Smtp,
            'host' => 'smtp.promofarma.int',
            'port' => 587,
            'username' => 'apps',
            'access_key_id' => null,
            'region' => null,
            'secret' => 'smtp-'.fake()->regexify('[a-zA-Z0-9]{16}'),
            'from_address' => 'noreply@promofarma.com.br',
            'tested_at' => null,
        ];
    }

    public function tested(): static
    {
        return $this->state(fn (array $attributes): array => ['tested_at' => now()]);
    }

    public function resend(): static
    {
        return $this->state(fn (array $attributes): array => [
            'driver' => MailDriver::Resend,
            'host' => null,
            'port' => null,
            'username' => null,
            'secret' => 're_'.fake()->regexify('[a-zA-Z0-9]{24}'),
        ]);
    }
}
