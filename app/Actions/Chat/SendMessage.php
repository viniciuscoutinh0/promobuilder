<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Actions\Skills\ResolveMessageSkills;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Queries\Skills\LatestRequestSkillsQuery;
use App\Queries\Skills\MessageSkillsQuery;
use Illuminate\Support\Facades\DB;

/**
 * Stores the user's prompt and queues the agent run that answers it.
 */
final readonly class SendMessage
{
    public function __construct(
        private EnsureDailyQuota $ensureDailyQuota,
        private ResolveMessageSkills $resolveSkills,
        private LatestRequestSkillsQuery $latestRequestSkills,
        private MessageSkillsQuery $activeSkills,
    ) {}

    /**
     * @param  array<string, mixed>|null  $answers
     * @param  list<int>|null  $attachments  ids of the project files attached to the request
     * @param  list<int>|null  $skills  ids of the catalog skills tagged on the request (ADR 0008). A follow-up
     *                                  request (see MessageKind::inheritsSkills) gets those of the request it
     *                                  continues, already checked then: only ones still active are kept.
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
        ?array $skills = null,
    ): Message {
        $this->ensureDailyQuota->handle($user);
        $skills = $kind->inheritsSkills()
            ? $this->activeSkills->handle($skills ?? $this->latestRequestSkills->handle($project))->modelKeys()
            : $this->resolveSkills->handle($user, $skills ?? []);

        [$prompt, $answer] = DB::transaction(function () use ($project, $user, $content, $kind, $autofixAttempt, $answers, $planMode, $attachments, $skills): array {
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
                'skills' => $skills === [] ? null : $skills,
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
