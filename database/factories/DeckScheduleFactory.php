<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DeckExportFormat;
use App\Enums\DeckFrequency;
use App\Models\DeckSchedule;
use App\Models\Project;
use App\Models\Version;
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
            'formats' => [DeckExportFormat::Pptx, DeckExportFormat::Pdf],
            'next_run_at' => now()->addDay(),
        ];
    }

    /**
     * Of a deck with a published version.
     */
    public function published(): static
    {
        return $this->afterCreating(function (DeckSchedule $schedule): void {
            $project = $schedule->project;
            $project->update(['published_version_id' => Version::factory()->for($project)->create()->id]);
        });
    }
}
