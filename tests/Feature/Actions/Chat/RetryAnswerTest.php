<?php

declare(strict_types=1);

use App\Actions\Chat\RetryAnswer;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\GenerateChangeJob;
use App\Models\AgentSkill;
use App\Models\Group;
use App\Models\Message;
use App\Models\Project;
use App\Models\ProjectMember;
use Illuminate\Support\Facades\Queue;

it('sends the typed request again with its skills, even ones whoever retries cannot pick', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $skill = AgentSkill::factory()->create();
    $skill->groups()->attach(Group::factory()->create());
    Message::factory()->for($project)->create(['content' => 'Crie uma tela', 'skills' => [$skill->id]]);
    $answer = Message::factory()->for($project)->assistant()->create(['status' => MessageStatus::Failed]);

    app(RetryAnswer::class)->handle($answer, $editor);

    $retried = $project->messages()->where('role', MessageRole::User->value)->latest('id')->first();
    expect($retried->content)->toBe('Crie uma tela')
        ->and($retried->user_id)->toBe($editor->id)
        ->and($retried->skills)->toBe([$skill->id]);
    Queue::assertPushed(GenerateChangeJob::class);
});

it('redoes a planning request in the planning mode', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['content' => 'Quero um app de trocas', 'plan_mode' => true]);
    $answer = Message::factory()->for($project)->assistant()->create(['status' => MessageStatus::Cancelled, 'plan_mode' => true]);

    app(RetryAnswer::class)->handle($answer, $project->owner);

    expect($project->messages()->where('role', MessageRole::User->value)->latest('id')->first()->plan_mode)->toBeTrue();
});

it('does not retry an answer to a request the platform sent', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['kind' => MessageKind::RuntimeFix]);
    $answer = Message::factory()->for($project)->assistant()->create();

    expect(app(RetryAnswer::class)->handle($answer, $project->owner))->toBeNull();
    Queue::assertNothingPushed();
});
