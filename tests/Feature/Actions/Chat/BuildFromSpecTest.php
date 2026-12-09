<?php

declare(strict_types=1);

use App\Actions\Chat\BuildFromSpec;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\SpecDraftState;
use App\Exceptions\Chat\NakanosExhausted;
use App\Jobs\BuildVersionJob;
use App\Jobs\GenerateChangeJob;
use App\Models\AgentSkill;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Services\Workspace\ProjectSpec;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\Queue;

usesTemporaryWorkspaces();

it('asks for the build of the approved draft with the skills of the last typed request', function (): void {
    Queue::fake([GenerateChangeJob::class, BuildVersionJob::class]);
    $project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($project);
    $skill = AgentSkill::factory()->create();
    Message::factory()->for($project)->create(['kind' => MessageKind::Prompt, 'plan_mode' => true, 'skills' => [$skill->id]]);
    $draft = Message::factory()->for($project)->assistant()->create(['plan_mode' => true, 'spec_state' => SpecDraftState::Pending, 'spec_draft' => "# Spec\n\n## Objetivo\nTrocas."]);

    app(BuildFromSpec::class)->handle($project, $project->owner, $draft);

    $request = $project->messages()->where('role', MessageRole::User->value)->latest('id')->first();
    expect($request->kind)->toBe(MessageKind::BuildSpec)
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

it('leaves the draft pending when the person has no nakanos, so nothing is approved without a build', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $user = User::factory()->create(['nakanos' => 0]);
    $project = Project::factory()->for($user, 'owner')->create();
    $draft = Message::factory()->for($project)->assistant()->create(['plan_mode' => true, 'spec_state' => SpecDraftState::Pending, 'spec_draft' => '# Spec']);

    expect(fn () => app(BuildFromSpec::class)->handle($project, $user, $draft))->toThrow(NakanosExhausted::class)
        ->and($draft->refresh()->spec_state)->toBe(SpecDraftState::Pending)
        ->and($project->versions()->count())->toBe(0)
        ->and($project->messages()->where('role', MessageRole::User->value)->exists())->toBeFalse();
});

it('asks for the presentation of the outline in a presentation project', function (bool $skipping): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->deck()->create();

    app(BuildFromSpec::class)->handle($project, $project->owner, null, skippingQuestions: $skipping);

    expect($project->messages()->where('role', MessageRole::User->value)->sole()->content)
        ->toEndWith($skipping ? 'monte a apresentação seguindo o roteiro do SPEC.md.' : BuildFromSpec::DECK_REQUEST);
})->with(['approving' => [false], 'skipping the questions' => [true]]);
