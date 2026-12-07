<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Actions\Nakanos\EnsureNakanos;
use App\Actions\Skills\ResolveMessageSkills;
use App\Data\Chat\ChatRequestData;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\SkillSource;
use App\Exceptions\Chat\GenerationInProgress;
use App\Exceptions\Chat\NakanosExhausted;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Exceptions\Skills\TooManyMessageSkills;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Queries\Chat\PreviousRequestQuery;
use App\Queries\Skills\MessageSkillsQuery;
use Illuminate\Support\Facades\DB;

final readonly class SendMessage
{
    public function __construct(
        private EnsureNakanos $ensureNakanos,
        private EnsureProjectIdle $ensureProjectIdle,
        private ResolveMessageSkills $resolveSkills,
        private PreviousRequestQuery $previousRequest,
        private MessageSkillsQuery $stillActiveSkills,
    ) {}

    /**
     * @return Message The pending answer.
     *
     * @throws NakanosExhausted
     * @throws GenerationInProgress
     * @throws SkillNotAvailable
     * @throws TooManyMessageSkills
     */
    public function handle(Project $project, User $user, ChatRequestData $request): Message
    {
        $this->ensureNakanos->handle($user);
        $skills = $this->skills($project, $user, $request);

        [$prompt, $answer] = DB::transaction(function () use ($project, $user, $request, $skills): array {
            $this->ensureProjectIdle->handle($project);

            $prompt = $project->messages()->create([
                'user_id' => $user->id,
                'role' => MessageRole::User,
                'kind' => $request->kind,
                'autofix_attempt' => $request->autofixAttempt,
                'answers' => $request->answers,
                'plan_mode' => $request->planMode,
                'attachments' => $request->attachments === [] ? null : $request->attachments,
                'skills' => $skills,
                'status' => MessageStatus::Completed,
                'content' => $request->content,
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

    /**
     * @return list<int>
     */
    private function skills(Project $project, User $user, ChatRequestData $request): array
    {
        return match ($request->skillSource) {
            SkillSource::Tagged => $this->resolveSkills->handle($user, $request->skills),
            SkillSource::Carried => $this->stillActiveSkills->handle($request->skills)->modelKeys(),
            SkillSource::InheritLatest => $this->stillActiveSkills->handle(
                $this->previousRequest->latestIn($project, MessageKind::Prompt)?->skills ?? [],
            )->modelKeys(),
        };
    }
}
