<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiModel>
 */
final class AiModelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_provider_id' => AiProvider::factory(),
            'name' => 'gpt-'.fake()->unique()->numerify('#.#-##'),
            'input_price' => '1.2500',
            'cache_read_price' => '0.1250',
            'cache_write_price' => null,
            'output_price' => '10.0000',
        ];
    }

    public function unpriced(): static
    {
        return $this->state(fn (array $attributes): array => [
            'input_price' => null,
            'cache_read_price' => null,
            'cache_write_price' => null,
            'output_price' => null,
        ]);
    }
}
