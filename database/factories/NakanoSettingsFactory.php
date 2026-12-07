<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\NakanoSettings;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NakanoSettings>
 */
final class NakanoSettingsFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'initial_nakanos' => 2000,
        ];
    }
}
