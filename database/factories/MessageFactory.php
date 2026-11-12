<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Message;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
final class MessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'user_id' => null,
            'role' => MessageRole::User,
            'kind' => MessageKind::Prompt,
            'autofix_attempt' => null,
            'status' => MessageStatus::Completed,
            'content' => fake()->sentence(),
            'model' => null,
            'input_tokens' => 0,
            'output_tokens' => 0,
            'error' => null,
        ];
    }

    public function assistant(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => MessageRole::Assistant,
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
