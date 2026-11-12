<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TokenUsage>
 */
final class TokenUsageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'date' => now()->toDateString(),
            'input_tokens' => 0,
            'output_tokens' => 0,
        ];
    }
}
