<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Data\Youtube\RecommendedVideoData;
use App\Data\Youtube\YoutubeVideoData;
use App\Enums\AiLevel;
use App\Models\AiAssessment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiAssessment>
 */
final class AiAssessmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'level' => null,
            'interest' => null,
            'reason' => null,
            'finished_at' => null,
        ];
    }

    /**
     * Concluded with a trail of one video: the person cannot start another.
     */
    public function withTrail(AiLevel $level = AiLevel::Beginner): static
    {
        return $this->finished($level)->state(fn (array $attributes): array => [
            'videos' => [new RecommendedVideoData(new YoutubeVideoData('abc123', 'Prompts na prática', 'Canal IA', null), 'Prompting', 'Peça um formulário.')],
        ]);
    }

    public function finished(AiLevel $level = AiLevel::Beginner): static
    {
        return $this->state(fn (array $attributes): array => [
            'level' => $level,
            'interest' => 'Apresentações',
            'reason' => 'Usa IA de vez em quando, sem técnica de prompt.',
            'videos' => [],
            'finished_at' => now(),
        ]);
    }
}
