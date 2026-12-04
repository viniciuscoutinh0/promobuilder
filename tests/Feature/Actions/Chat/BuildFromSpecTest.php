<?php

declare(strict_types=1);

use App\Actions\Chat\BuildFromSpec;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\SpecDraftState;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Jobs\BuildVersionJob;
use App\Jobs\GenerateChangeJob;
use App\Models\AgentSkill;
use App\Models\Message;
use App\Models\Project;
use App\Models\TokenUsage;
use App\Models\User;
use App\Services\Workspace\ProjectSpec;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\Queue;

usesTemporaryWorkspaces();

it('approves the pending draft as SPEC.md, then asks for the build with the skills of the last typed request', function (): void {
    Queue::fake([GenerateChangeJob::class, BuildVersionJob::class]);
    $project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($project);
    $skill = AgentSkill::factory()->create();
    Message::factory()->for($project)->create(['kind' => MessageKind::Prompt, 'plan_mode' => true, 'skills' => [$skill->id]]);
    $draft = Message::factory()->for($project)->assistant()->create(['plan_mode' => true, 'spec_state' => SpecDraftState::Pending, 'spec_draft' => "# Spec\n\n## Objetivo\nTrocas."]);

    app(BuildFromSpec::class)->handle($project, $project->owner, $draft);

    $request = $project->messages()->where('role', MessageRole::User->value)->latest('id')->first();
    expect($draft->refresh()->spec_state)->toBe(SpecDraftState::Approved)
        ->and(app(ProjectWorkspace::class)->readFile($project, ProjectSpec::PATH))->toContain('Trocas.')
        ->and($request->kind)->toBe(MessageKind::BuildSpec)
        ->and($request->plan_mode)->toBeFalse()
        ->and($request->content)->toBe(BuildFromSpec::REQUEST)
        ->and($request->skills)->toBe([$skill->id]);
    Queue::assertPushed(GenerateChangeJob::class);
});

it('asks the agent to record what it assumed when the person skips the questions', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    app(BuildFromSpec::class)->handle($project, $project->owner, null, skippingQuestions: true);

    expect($project->messages()->where('role', MessageRole::User->value)->sole()->content)->toContain(ProjectSpec::ASSUMED_DECISIONS);
});

it('leaves the draft pending when the quota is spent, so nothing is approved without a build', function (): void {
    $this->freezeTime();
    Queue::fake([GenerateChangeJob::class]);
    $user = User::factory()->create(['daily_token_limit' => 1000]);
    $project = Project::factory()->for($user, 'owner')->create();
    TokenUsage::factory()->for($user)->create(['input_tokens' => 800, 'output_tokens' => 200]);
    $draft = Message::factory()->for($project)->assistant()->create(['plan_mode' => true, 'spec_state' => SpecDraftState::Pending, 'spec_draft' => '# Spec']);

    expect(fn () => app(BuildFromSpec::class)->handle($project, $user, $draft))->toThrow(DailyQuotaExceeded::class)
        ->and($draft->refresh()->spec_state)->toBe(SpecDraftState::Pending)
        ->and($project->versions()->count())->toBe(0)
        ->and($project->messages()->where('role', MessageRole::User->value)->exists())->toBeFalse();
});
