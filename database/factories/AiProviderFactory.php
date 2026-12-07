<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiDriver;
use App\Models\AiProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiProvider>
 */
final class AiProviderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'driver' => AiDriver::OpenAi,
            'api_key' => 'sk-test-'.fake()->regexify('[a-zA-Z0-9]{24}'),
            'url' => null,
            'api_version' => null,
            'store' => false,
        ];
    }

    public function anthropic(): static
    {
        return $this->state(fn (array $attributes): array => ['driver' => AiDriver::Anthropic]);
    }

    public function azure(): static
    {
        return $this->state(fn (array $attributes): array => [
            'driver' => AiDriver::Azure,
            'url' => 'https://promofarma.openai.azure.com',
            'api_version' => '2025-04-01-preview',
        ]);
    }
}
