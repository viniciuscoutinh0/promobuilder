<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\GrantableKind;
use App\Models\SourceFolder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SourceFolder>
 */
final class SourceFolderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => GrantableKind::Dataset,
            'name' => 'Pasta '.fake()->unique()->numberBetween(1, 1_000_000),
        ];
    }
}
