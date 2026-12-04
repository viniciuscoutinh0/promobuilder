<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Data\Chat\QuestionData;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\QuestionType;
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

    /**
     * An agent answer that asked a round of questions (ADR 0005), by default a single and a multiple choice one.
     *
     * @param  list<QuestionData>|null  $questions
     */
    public function questionRound(?array $questions = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => MessageRole::Assistant,
            'status' => MessageStatus::Completed,
            'content' => 'Antes de começar, preciso de algumas respostas.',
            'questions' => $questions ?? [
                QuestionData::numbered(1, 'Quem usa o app?', QuestionType::Single, [
                    ['label' => 'A equipe da loja', 'description' => 'Só funcionários.', 'recommended' => true],
                    ['label' => 'Toda a empresa', 'description' => 'Qualquer login.', 'recommended' => false],
                ]),
                QuestionData::numbered(2, 'Quais telas?', QuestionType::Multiple, [
                    ['label' => 'Cadastro', 'description' => 'Formulário.', 'recommended' => true],
                    ['label' => 'Relatório', 'description' => 'Tabela.', 'recommended' => true],
                ]),
            ],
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
