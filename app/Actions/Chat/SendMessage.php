<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Stores the user's prompt and queues the agent run that answers it.
 */
final readonly class SendMessage
{
    public function __construct(private EnsureDailyQuota $ensureDailyQuota) {}

    /**
     * @param  array<string, mixed>|null  $answers
     * @param  list<int>|null  $attachments  ids of the project files attached to the request
     */
    public function handle(
        Project $project,
        User $user,
        string $content,
        MessageKind $kind = MessageKind::Prompt,
        ?int $autofixAttempt = null,
        ?array $answers = null,
        bool $planMode = false,
        ?array $attachments = null,
    ): Message {
        $this->ensureDailyQuota->handle($user);

        [$prompt, $answer] = DB::transaction(function () use ($project, $user, $content, $kind, $autofixAttempt, $answers, $planMode, $attachments): array {
            // Lock the project row so two prompts cannot both pass the in-progress check.
            app(EnsureProjectIdle::class)->handle($project);

            $prompt = $project->messages()->create([
                'user_id' => $user->id,
                'role' => MessageRole::User,
                'kind' => $kind,
                'autofix_attempt' => $autofixAttempt,
                'answers' => $answers,
                'plan_mode' => $planMode,
                'attachments' => $attachments === [] ? null : $attachments,
                'status' => MessageStatus::Completed,
                'content' => $content,
            ]);

            $answer = $project->messages()->create([
                'role' => MessageRole::Assistant,
                'status' => MessageStatus::Pending,
                'content' => '',
            ]);

            return [$prompt, $answer];
        });

        GenerateChangeJob::dispatch($prompt->id, $answer->id)->afterCommit();

        return $answer;
    }
}
