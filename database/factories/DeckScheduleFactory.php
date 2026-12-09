<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DeckFrequency;
use App\Models\DeckSchedule;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeckSchedule>
 */
final class DeckScheduleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory()->deck(),
            'owner_id' => fn (array $attributes) => Project::query()->find($attributes['project_id'])?->owner_id,
            'frequency' => DeckFrequency::Weekly,
            'weekday' => 1,
            'month_day' => null,
            'time' => '08:00',
            'formats' => ['pptx', 'pdf'],
            'next_run_at' => now()->addDay(),
        ];
    }
}
