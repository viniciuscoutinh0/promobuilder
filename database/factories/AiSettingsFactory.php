<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AiModel;
use App\Models\AiSettings;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiSettings>
 */
final class AiSettingsFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code_model_id' => AiModel::factory(),
            'autofix_model_id' => null,
        ];
    }

    public function empty(): static
    {
        return $this->state(fn (array $attributes): array => ['code_model_id' => null, 'autofix_model_id' => null]);
    }
}
