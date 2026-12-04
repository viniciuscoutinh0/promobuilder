<?php

declare(strict_types=1);

use App\Actions\Chat\SendTypedRequest;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Jobs\GenerateChangeJob;
use App\Models\AgentSkill;
use App\Models\Message;
use App\Models\Project;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake([GenerateChangeJob::class]);
});

function lastTypedRequest(Project $project): Message
{
    return $project->messages()->where('role', MessageRole::User->value)->latest('id')->firstOrFail();
}

it('sends a new request, with its tags and mode, when no round of questions is open', function (): void {
    $project = Project::factory()->create();
    $skill = AgentSkill::factory()->create();

    app(SendTypedRequest::class)->handle($project, $project->owner, 'Crie uma tela', planMode: true, skills: [$skill->id]);

    $request = lastTypedRequest($project);
    expect($request->kind)->toBe(MessageKind::Prompt)
        ->and($request->plan_mode)->toBeTrue()
        ->and($request->skills)->toBe([$skill->id]);
});

it('answers the open round in its mode, keeping the skills of the request the interview started from', function (): void {
    $project = Project::factory()->create();
    $skill = AgentSkill::factory()->create();
    Message::factory()->for($project)->create(['skills' => [$skill->id]]);
    Message::factory()->for($project)->questionRound()->create(['plan_mode' => true]);

    app(SendTypedRequest::class)->handle($project, $project->owner, 'Só a equipe da loja', planMode: false);

    $request = lastTypedRequest($project);
    expect($request->kind)->toBe(MessageKind::Answers)
        ->and($request->plan_mode)->toBeTrue()
        ->and($request->skills)->toBe([$skill->id]);
});

it('answers the open round with the skills the person tagged on the answer', function (): void {
    $project = Project::factory()->create();
    $earlier = AgentSkill::factory()->create();
    $tagged = AgentSkill::factory()->create();
    Message::factory()->for($project)->create(['skills' => [$earlier->id]]);
    Message::factory()->for($project)->questionRound()->create();

    app(SendTypedRequest::class)->handle($project, $project->owner, 'Só a equipe da loja', planMode: false, skills: [$tagged->id]);

    $request = lastTypedRequest($project);
    expect($request->kind)->toBe(MessageKind::Answers)
        ->and($request->skills)->toBe([$tagged->id]);
});
