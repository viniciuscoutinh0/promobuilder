<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AppEnvironment;
use App\Enums\EmailSendStatus;
use App\Models\EmailSend;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailSend>
 */
final class EmailSendFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'environment' => AppEnvironment::Production,
            'version_id' => null,
            'user_id' => User::factory(),
            'template' => 'pedido-confirmado',
            'recipients' => ['to' => ['ana@promofarma.com.br'], 'cc' => [], 'bcc' => []],
            'reply_to' => null,
            'attachments' => null,
            'status' => EmailSendStatus::Queued,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => EmailSendStatus::Sent, 'sent_at' => now(), 'provider_message_id' => 'msg-1']);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => EmailSendStatus::Failed, 'error' => 'Connection refused']);
    }

    public function preview(): static
    {
        return $this->state(fn (array $attributes): array => ['environment' => AppEnvironment::Preview]);
    }
}
