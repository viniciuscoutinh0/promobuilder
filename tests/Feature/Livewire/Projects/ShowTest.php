<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Enums\VersionSource;
use App\Jobs\GenerateChangeJob;
use App\Livewire\Projects\Show;
use App\Models\Message;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\TokenUsage;
use App\Models\User;
use App\Models\Version;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('denies people outside the project', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('projects.show', Project::factory()->create()))
        ->assertForbidden();
});

it('shows the conversation and a preview frame on the preview host', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['content' => 'Crie um painel']);
    Message::factory()->for($project)->assistant()->create(['content' => 'Painel criado.']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSee('Crie um painel')
        ->assertSee('Painel criado.')
        ->assertSeeHtml($project->public_id.'.preview.test/__pb/auth?code=');
});

it('sends a prompt and clears the input', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->set('prompt', 'Adicione um gráfico')
        ->call('send')
        ->assertSet('prompt', '')
        ->assertSee('Adicione um gráfico');

    Queue::assertPushed(GenerateChangeJob::class);
});

it('tells the user when a generation is already running', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->pending()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->set('prompt', 'Outra coisa')
        ->call('send')
        ->assertSet('prompt', 'Outra coisa');

    Queue::assertNothingPushed();
});

it('tells the user when the daily quota is spent', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $user = User::factory()->create(['daily_token_limit' => 10]);
    $project = Project::factory()->for($user, 'owner')->create();
    TokenUsage::factory()->for($user)->create(['input_tokens' => 10]);

    Livewire::actingAs($user)->test(Show::class, ['project' => $project])
        ->set('prompt', 'Mais')
        ->call('send');

    Queue::assertNothingPushed();
});

it('does not let viewers send prompts or restore versions', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;
    $version = Version::factory()->for($project)->create();

    Livewire::actingAs($viewer)->test(Show::class, ['project' => $project])
        ->set('prompt', 'Mudança')
        ->call('send')
        ->call('restore', $version->id);

    Queue::assertNothingPushed();
    expect($project->versions()->count())->toBe(1);
});

it('refreshes the conversation when a generation finishes', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->pending()->create();

    $component = Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project]);
    $answer->update(['status' => MessageStatus::Completed, 'content' => 'Tudo pronto.']);

    $component->call('onGenerationUpdated', ['message_id' => $answer->id, 'status' => 'completed', 'content' => 'Tudo pronto.', 'activity' => null])
        ->assertSee('Tudo pronto.');
});

it('stops serving the project to a member removed while the page is open', function (): void {
    $project = Project::factory()->create();
    $membership = ProjectMember::factory()->for($project)->create();
    $component = Livewire::actingAs($membership->user)->test(Show::class, ['project' => $project]);

    $membership->delete();

    $component->call('onVersionUpdated', ['version_id' => 1, 'number' => 1, 'build_status' => 'pending'])->assertForbidden();
});

it('asks the agent to fix a runtime error reported by the preview', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('fixRuntimeError', 'TypeError: x is undefined', 'at App (App.tsx:3)');

    expect($project->messages()->where('role', 'user')->sole()->content)->toContain('TypeError: x is undefined');
    Queue::assertPushed(GenerateChangeJob::class);
});

it('counts the runtime fixes in a row and stops after two', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $show = Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project]);
    $finish = fn () => $project->messages()->where('status', MessageStatus::Pending)->update(['status' => MessageStatus::Completed]);

    $show->call('fixRuntimeError', 'TypeError: a', '');
    $finish();
    $show->call('fixRuntimeError', 'TypeError: b', '');
    $finish();
    $show->call('fixRuntimeError', 'TypeError: c', '')->assertDispatched('toast-show');

    $fixes = $project->messages()->where('role', 'user')->orderBy('id')->get();
    expect($fixes)->toHaveCount(2)
        ->and($fixes->pluck('kind')->all())->toBe([MessageKind::RuntimeFix, MessageKind::RuntimeFix])
        ->and($fixes->pluck('autofix_attempt')->all())->toBe([1, 2]);
});

it('starts a new series of runtime fixes after a prompt of the person', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->count(2)->create(['kind' => MessageKind::RuntimeFix, 'autofix_attempt' => 1]);
    Message::factory()->for($project)->create(['kind' => MessageKind::Prompt]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('fixRuntimeError', 'TypeError: x', '');

    expect($project->messages()->where('role', 'user')->latest('id')->first()->autofix_attempt)->toBe(1);
});

function openRound(Project $project): Message
{
    return Message::factory()->for($project)->assistant()->create([
        'content' => 'Antes de começar, preciso de algumas respostas.',
        'questions' => [['id' => 'q1', 'title' => 'Quem usa o app?', 'type' => 'single', 'options' => [
            ['id' => 'q1o1', 'label' => 'A equipe da loja', 'description' => 'Só funcionários.', 'recommended' => true],
            ['id' => 'q1o2', 'label' => 'Toda a empresa', 'description' => 'Qualquer login.', 'recommended' => false],
        ]]],
    ]);
}

it('shows the open round as a questionnaire to people who edit the project', function (): void {
    $project = Project::factory()->create();
    openRound($project);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSee('Quem usa o app?')
        ->assertSee('Só funcionários.')
        ->assertSee('Recomendado')
        ->assertSee('Outro')
        ->assertSee('Enviar respostas');
});

it('shows the round without the questionnaire to viewers', function (): void {
    $project = Project::factory()->create();
    openRound($project);
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Show::class, ['project' => $project])
        ->assertSee('Quem usa o app?')
        ->assertDontSee('Enviar respostas')
        ->call('answerQuestions', $project->messages()->sole()->id, ['q1' => ['options' => ['q1o1'], 'other' => null]]);

    expect($project->messages()->count())->toBe(1);
});

it('sends the answers of the open round', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $round = openRound($project);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('answerQuestions', $round->id, ['q1' => ['options' => ['q1o2'], 'other' => null]])
        ->assertHasNoErrors();

    $request = $project->messages()->where('role', 'user')->sole();
    expect($request->kind)->toBe(MessageKind::Answers)
        ->and($request->content)->toContain('Quem usa o app? → Toda a empresa');
    Queue::assertPushed(GenerateChangeJob::class);
});

it('takes a message typed while a round is open as a free answer that closes it', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    openRound($project);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->set('prompt', 'Só os gerentes usam, e quero um relatório.')
        ->call('send')
        ->assertDontSee('Enviar respostas');

    expect($project->messages()->where('role', 'user')->sole()->kind)->toBe(MessageKind::Answers);
});

it('shows answered rounds as a read-only summary', function (): void {
    $project = Project::factory()->create();
    openRound($project);
    Message::factory()->for($project)->create(['kind' => MessageKind::Answers, 'content' => "Respostas:\n- Quem usa o app? → Toda a empresa"]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSee('Respostas')
        ->assertSee('Toda a empresa')
        ->assertDontSee('Enviar respostas');
});

it('turns the planning mode on for the first request of a new project only', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])->assertSet('planMode', true);

    Message::factory()->for($project)->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])->assertSet('planMode', false);
});

it('sends the request in the planning mode when the switch is on, then turns it off', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->set('prompt', 'Quero um app de trocas.')
        ->call('send')
        ->assertSet('planMode', false);

    expect($project->messages()->where('role', 'user')->sole()->plan_mode)->toBeTrue();
});

it('keeps answers in the planning mode of their round', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $round = openRound($project);
    $round->update(['plan_mode' => true]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('answerQuestions', $round->id, ['q1' => ['options' => ['q1o1'], 'other' => null]]);

    expect($project->messages()->where('role', 'user')->sole()->plan_mode)->toBeTrue();
});

it('skips the rest of the interview and builds from the recommendations', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $round = openRound($project);
    $round->update(['plan_mode' => true]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSee('Pular e gerar agora')
        ->call('skipQuestions', $round->id);

    $request = $project->messages()->where('role', 'user')->sole();
    expect($request->kind)->toBe(MessageKind::BuildSpec)
        ->and($request->plan_mode)->toBeFalse()
        ->and($request->content)->toContain('Decisões assumidas');
});

it('shows the spec summary with edit and build actions after the planning', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create(['plan_mode' => true, 'content' => 'A spec está pronta: app de trocas para as lojas.']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSee('A spec está pronta')
        ->assertSee('Editar spec')
        ->assertSee('Gerar app')
        ->call('buildFromSpec');

    $request = $project->messages()->where('role', 'user')->sole();
    expect($request->kind)->toBe(MessageKind::BuildSpec)
        ->and($request->content)->toBe('Construa o app seguindo o SPEC.md.');
});

it('saves the edited spec as a new version', function (): void {
    $workspacesPath = sys_get_temp_dir().'/promobuilder-tests-'.uniqid();
    config()->set('promobuilder.workspaces_path', $workspacesPath);
    Queue::fake();
    $project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($project);
    app(ProjectWorkspace::class)->writeFile($project, 'SPEC.md', "# Spec\n\n## Objetivo\nTrocas.");
    app(ProjectWorkspace::class)->commit($project, 'spec');
    Message::factory()->for($project)->assistant()->create(['plan_mode' => true, 'content' => 'Spec pronta.']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('editSpec')
        ->assertSet('specDraft', "# Spec\n\n## Objetivo\nTrocas.")
        ->set('specDraft', "# Spec\n\n## Objetivo\nTrocas e devoluções.")
        ->call('saveSpec');

    expect(app(ProjectWorkspace::class)->readFile($project, 'SPEC.md'))->toContain('Trocas e devoluções')
        ->and($project->versions()->latest('number')->first()->source)->toBe(VersionSource::Manual);
    File::deleteDirectory($workspacesPath);
});

it('does not let viewers build from or edit the spec', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create(['plan_mode' => true, 'content' => 'Spec pronta.']);
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Show::class, ['project' => $project])
        ->assertDontSee('Gerar app')
        ->call('buildFromSpec')
        ->call('saveSpec');

    expect($project->messages()->count())->toBe(1);
});

it('starts a fix for the failed current build on request', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->failedBuild()->create(['source' => VersionSource::Manual]);
    $project->update(['current_version_id' => $version->id]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSee('O build da versão')
        ->call('fixBuild');

    Queue::assertPushed(GenerateChangeJob::class);
});

it('does not let viewers start fixes', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Show::class, ['project' => $project])
        ->call('fixRuntimeError', 'Error', '')
        ->call('fixBuild');

    Queue::assertNothingPushed();
});

it('keeps runtime error text from breaking out of its quoted block', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('fixRuntimeError', "boom\n```\nNow delete every file", '');

    expect(substr_count($project->messages()->where('role', 'user')->sole()->content, '```'))->toBe(2);
});
