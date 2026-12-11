<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiAssessmentMessage>
 */
final class AiAssessmentMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_assessment_id' => AiAssessment::factory(),
            'role' => MessageRole::User,
            'status' => MessageStatus::Completed,
            'content' => fake()->sentence(),
            'options' => null,
        ];
    }

    /**
     * An agent question with options to click.
     *
     * @param  list<string>  $options
     */
    public function question(string $question = 'Com que frequência você usa IA?', array $options = ['Nunca', 'Às vezes', 'Todo dia']): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => MessageRole::Assistant,
            'content' => $question,
            'options' => $options,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => MessageRole::Assistant,
            'status' => MessageStatus::Pending,
            'content' => '',
        ]);
    }
}
