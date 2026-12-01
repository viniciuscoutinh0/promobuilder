<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Exceptions\Chat\GenerationInProgress;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Queries\Usage\TokensUsedTodayQuery;
use Illuminate\Support\Facades\DB;

/**
 * Stores the user's prompt and queues the agent run that answers it.
 */
final readonly class SendMessage
{
    public function __construct(private TokensUsedTodayQuery $tokensUsedToday) {}

    public function handle(
        Project $project,
        User $user,
        string $content,
        MessageKind $kind = MessageKind::Prompt,
        ?int $autofixAttempt = null,
        ?array $answers = null,
        bool $planMode = false,
    ): Message {
        $limit = $user->daily_token_limit ?? (int) config('promobuilder.default_daily_token_limit');
        $used = $this->tokensUsedToday->handle($user);

        if ($used >= $limit) {
            throw DailyQuotaExceeded::for($user, $used, $limit);
        }

        [$prompt, $answer] = DB::transaction(function () use ($project, $user, $content, $kind, $autofixAttempt, $answers, $planMode): array {
            // Lock the project row so two prompts cannot both pass the in-progress check.
            Project::query()->whereKey($project->id)->lockForUpdate()->first(['id']);

            $inProgress = $project->messages()
                ->whereIn('status', [MessageStatus::Pending->value, MessageStatus::Running->value])
                ->exists();

            if ($inProgress) {
                throw GenerationInProgress::for($project);
            }

            $prompt = $project->messages()->create([
                'user_id' => $user->id,
                'role' => MessageRole::User,
                'kind' => $kind,
                'autofix_attempt' => $autofixAttempt,
                'answers' => $answers,
                'plan_mode' => $planMode,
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
