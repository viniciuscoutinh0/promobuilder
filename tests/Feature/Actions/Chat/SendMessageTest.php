<?php

declare(strict_types=1);

use App\Actions\Chat\SendMessage;
use App\Data\Chat\ChatRequestData;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\SkillSource;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Exceptions\Chat\GenerationInProgress;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Jobs\GenerateChangeJob;
use App\Models\AgentSkill;
use App\Models\Message;
use App\Models\Project;
use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

it('stores the prompt, a pending answer and queues the generation', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    $answer = app(SendMessage::class)->handle($project, $project->owner, ChatRequestData::typed('Crie uma tela de login'));

    $prompt = $project->messages()->where('role', MessageRole::User->value)->sole();
    expect($prompt->content)->toBe('Crie uma tela de login')
        ->and($prompt->user_id)->toBe($project->owner_id)
        ->and($answer->role)->toBe(MessageRole::Assistant)
        ->and($answer->status)->toBe(MessageStatus::Pending);
    Queue::assertPushed(GenerateChangeJob::class, fn (GenerateChangeJob $job): bool => $job->promptId === $prompt->id && $job->answerId === $answer->id);
});

it('refuses a new prompt while a generation is pending or running', function (MessageStatus $status): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create(['status' => $status]);

    expect(fn () => app(SendMessage::class)->handle($project, $project->owner, ChatRequestData::typed('Outra mudança')))
        ->toThrow(GenerationInProgress::class);
    Queue::assertNothingPushed();
})->with([MessageStatus::Pending, MessageStatus::Running]);

it('refuses a prompt when the user spent the daily quota', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $user = User::factory()->create(['daily_token_limit' => 1000]);
    $project = Project::factory()->for($user, 'owner')->create();
    TokenUsage::factory()->for($user)->create(['input_tokens' => 800, 'output_tokens' => 200]);

    expect(fn () => app(SendMessage::class)->handle($project, $user, ChatRequestData::typed('Mais uma')))
        ->toThrow(DailyQuotaExceeded::class);
});

it('ignores token usage from previous days', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $user = User::factory()->create(['daily_token_limit' => 1000]);
    $project = Project::factory()->for($user, 'owner')->create();
    TokenUsage::factory()->for($user)->create(['date' => now()->subDay()->toDateString(), 'input_tokens' => 5000]);

    app(SendMessage::class)->handle($project, $user, ChatRequestData::typed('Mais uma'));

    Queue::assertPushed(GenerateChangeJob::class);
});

it('keeps the files attached to the request', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    app(SendMessage::class)->handle($project, $project->owner, ChatRequestData::typed('Use a planilha', attachments: [3, 7]));

    expect($project->messages()->where('role', MessageRole::User->value)->sole()->attachments)->toBe([3, 7]);
});

it('keeps the catalog skills tagged on the request', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $skill = AgentSkill::factory()->create();

    app(SendMessage::class)->handle($project, $project->owner, ChatRequestData::typed('Crie uma tela', skills: [$skill->id]));

    expect($project->messages()->where('role', MessageRole::User->value)->sole()->skills)->toBe([$skill->id]);
});

it('refuses a tagged skill the author cannot use before storing anything', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    expect(fn () => app(SendMessage::class)->handle($project, $project->owner, ChatRequestData::typed('Crie', skills: [AgentSkill::factory()->inactive()->create()->id])))
        ->toThrow(SkillNotAvailable::class);
    expect($project->messages()->count())->toBe(0);
});

it('lets an automatic fix carry the skills of the request it repairs, minus those turned off or deleted', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $kept = AgentSkill::factory()->create();
    $off = AgentSkill::factory()->inactive()->create();

    app(SendMessage::class)->handle($project, $project->owner, new ChatRequestData('Corrija', MessageKind::Autofix, SkillSource::Carried, [$off->id, 999, $kept->id], autofixAttempt: 1));

    expect($project->messages()->where('role', MessageRole::User->value)->sole()->skills)->toBe([$kept->id]);
});

it('lets a follow-up request carry the skills of the last typed request', function (MessageKind $kind): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $skill = AgentSkill::factory()->create();
    Message::factory()->for($project)->create(['role' => MessageRole::User, 'kind' => MessageKind::Prompt, 'skills' => [$skill->id]]);
    Message::factory()->for($project)->assistant()->create();

    app(SendMessage::class)->handle($project, $project->owner, ChatRequestData::followUp('Continue', $kind));

    expect($project->messages()->where('role', MessageRole::User->value)->latest('id')->first()->skills)->toBe([$skill->id]);
})->with([MessageKind::RuntimeFix, MessageKind::BuildSpec, MessageKind::Answers]);

it('checks the tags a person adds to a follow-up like any other tag', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    expect(fn () => app(SendMessage::class)->handle($project, $project->owner, new ChatRequestData('Resposta', MessageKind::Answers, SkillSource::Tagged, [AgentSkill::factory()->inactive()->create()->id])))
        ->toThrow(SkillNotAvailable::class);
});
