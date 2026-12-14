<?php

declare(strict_types=1);

use App\Data\Chat\QuestionData;
use App\Enums\FeedbackRating;
use App\Enums\FeedbackReason;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\NakanoTransactionKind;
use App\Enums\ProjectFileStatus;
use App\Enums\ProjectRole;
use App\Enums\QuestionType;
use App\Enums\SourceAccess;
use App\Enums\SpecDraftState;
use App\Enums\VersionSource;
use App\Jobs\BuildVersionJob;
use App\Jobs\ExtractProjectFileJob;
use App\Jobs\GenerateChangeJob;
use App\Livewire\Projects\Chat;
use App\Livewire\Projects\DataAccess;
use App\Livewire\Projects\DataRequest;
use App\Models\AgentSkill;
use App\Models\AiSettings;
use App\Models\Dataset;
use App\Models\Group;
use App\Models\Message;
use App\Models\MessageFeedback;
use App\Models\NakanoTransaction;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

usesTemporaryWorkspaces();

it('warns the editors when no AI model is configured', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSee('A IA ainda não foi configurada.');

    AiSettings::factory()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertDontSee('A IA ainda não foi configurada.');
});

it('sends a prompt and clears the input', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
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

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->set('prompt', 'Outra coisa')
        ->call('send')
        ->assertDispatched('toast-show')
        ->assertSet('prompt', 'Outra coisa');

    Queue::assertNothingPushed();
});

it('tells the user when the person has no nakanos', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $user = User::factory()->create(['nakanos' => 0]);
    $project = Project::factory()->for($user, 'owner')->create();

    Livewire::actingAs($user)->test(Chat::class, ['project' => $project])
        ->set('prompt', 'Mais')
        ->call('send')
        ->assertDispatched('toast-show');

    Queue::assertNothingPushed();
});

it('does not let viewers send prompts', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Chat::class, ['project' => $project])
        ->set('prompt', 'Mudança')
        ->call('send');

    Queue::assertNothingPushed();
});

it('refreshes the conversation when a generation finishes', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->pending()->create();

    $component = Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project]);
    $answer->update(['status' => MessageStatus::Completed, 'content' => 'Tudo pronto.']);

    $component->call('onGenerationUpdated', ['message_id' => $answer->id, 'status' => 'completed', 'content' => 'Tudo pronto.', 'activity' => null])
        ->assertSee('Tudo pronto.');
});

it('stops serving the project to a member removed while the page is open', function (): void {
    $project = Project::factory()->create();
    $membership = ProjectMember::factory()->for($project)->create();
    $component = Livewire::actingAs($membership->user)->test(Chat::class, ['project' => $project]);

    $membership->delete();

    $component->call('onVersionUpdated', ['version_id' => 1, 'number' => 1, 'build_status' => 'pending'])->assertForbidden();
});

it('asks the agent to fix a runtime error reported by the preview', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('fixRuntimeError', 'TypeError: x is undefined', 'at App (App.tsx:3)')
        ->assertSee('TypeError: x is undefined');

    Queue::assertPushed(GenerateChangeJob::class);
});

it('tells the person to describe the problem once the runtime fixes in a row ran out', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->count(2)->create(['kind' => MessageKind::RuntimeFix]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('fixRuntimeError', 'TypeError: c', '')
        ->assertDispatched('toast-show');

    Queue::assertNothingPushed();
});

function openRound(Project $project): Message
{
    return Message::factory()->for($project)->questionRound()->create();
}

it('shows the open round as a questionnaire to people who edit the project', function (): void {
    $project = Project::factory()->create();
    openRound($project);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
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

    Livewire::actingAs($viewer)->test(Chat::class, ['project' => $project])
        ->assertSee('Quem usa o app?')
        ->assertDontSee('Enviar respostas')
        ->call('answerQuestions', $project->messages()->sole()->id, ['q1' => ['options' => ['q1o1'], 'other' => null], 'q2' => ['options' => ['q2o1'], 'other' => null]]);

    expect($project->messages()->count())->toBe(1);
});

it('tags skills on the request, sends them with it and clears the tags', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $skill = AgentSkill::factory()->create(['title' => 'Laws of UX']);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('tagSkill', $skill->id)
        ->assertSet('skillIds', [$skill->id])
        ->assertSee('Laws of UX')
        ->set('prompt', 'Crie uma tela')
        ->call('send')
        ->assertSet('skillIds', []);

    expect($project->messages()->where('role', MessageRole::User->value)->sole()->skills)->toBe([$skill->id]);
});

it('shows the skills tagged on each sent request, and when one was deleted', function (): void {
    $project = Project::factory()->create();
    $skill = AgentSkill::factory()->create(['title' => 'Laws of UX']);
    Message::factory()->for($project)->create(['role' => MessageRole::User, 'content' => 'Crie uma tela', 'skills' => [$skill->id, 999]]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSeeInOrder(['Crie uma tela', 'Laws of UX', 'Habilidade removida']);
});

it('takes at most three skills and only ones the person may use, and lets one be untagged', function (): void {
    $project = Project::factory()->create();
    $skills = AgentSkill::factory()->count(4)->create();
    $hidden = AgentSkill::factory()->create();
    $hidden->groups()->attach(Group::factory()->create());

    $component = Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project]);
    foreach ($skills as $skill) {
        $component->call('tagSkill', $skill->id);
    }

    $component->assertSet('skillIds', $skills->take(3)->modelKeys())
        ->call('untagSkill', $skills[0]->id)
        ->call('tagSkill', $hidden->id)
        ->assertSet('skillIds', [$skills[1]->id, $skills[2]->id]);
});

it('sends the answers of the open round', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $round = openRound($project);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('answerQuestions', $round->id, ['q1' => ['options' => ['q1o2'], 'other' => null], 'q2' => ['options' => ['q2o1'], 'other' => null]])
        ->assertDontSee('Enviar respostas');

    Queue::assertPushed(GenerateChangeJob::class);
});

it('takes a message typed while a round is open as a free answer that closes it', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    openRound($project);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->set('prompt', 'Só os gerentes usam, e quero um relatório.')
        ->call('send')
        ->assertDontSee('Enviar respostas');

    expect($project->messages()->where('role', MessageRole::User->value)->sole()->kind)->toBe(MessageKind::Answers);
});

it('turns the planning mode on for the first request of a new project only', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])->assertSet('planMode', true);

    Message::factory()->for($project)->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])->assertSet('planMode', false);
});

it('sends the request in the planning mode when the switch is on, then turns it off', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->set('prompt', 'Quero um app de trocas.')
        ->call('send')
        ->assertSet('planMode', false);

    expect($project->messages()->where('role', MessageRole::User->value)->sole()->plan_mode)->toBeTrue();
});

it('skips the rest of the interview and builds from the recommendations', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $round = openRound($project);
    $round->update(['plan_mode' => true]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSee('Pular e gerar agora')
        ->call('skipQuestions', $round->id);

    expect($project->messages()->where('role', MessageRole::User->value)->sole()->kind)->toBe(MessageKind::BuildSpec);
    Queue::assertPushed(GenerateChangeJob::class);
});

it('shows the spec draft with edit, discard and approve actions after the planning', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create([
        'plan_mode' => true, 'content' => 'A spec está pronta: app de trocas para as lojas.',
        'spec_state' => SpecDraftState::Pending, 'spec_draft' => "# Spec\n\n## Objetivo\nTrocas nas lojas.",
    ]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSee('A spec está pronta')
        ->assertSee('Trocas nas lojas.')
        ->assertSee('Aguardando aprovação')
        ->assertSee('Editar')
        ->assertSee('Descartar')
        ->assertSee('Aprovar e gerar app');
});

it('approves the draft as the project SPEC.md and builds the app from it', function (): void {
    Queue::fake([GenerateChangeJob::class, BuildVersionJob::class]);
    $project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($project);
    Message::factory()->for($project)->assistant()->create([
        'plan_mode' => true, 'spec_state' => SpecDraftState::Pending, 'spec_draft' => "# Spec\n\n## Objetivo\nTrocas.",
    ]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('approveSpec')
        ->assertSee('Aprovada')
        ->assertDontSee('Aprovar e gerar app');

    Queue::assertPushed(GenerateChangeJob::class);
});

it('discards the draft without touching the project', function (): void {
    $project = Project::factory()->create();
    $draft = Message::factory()->for($project)->assistant()->create(['plan_mode' => true, 'spec_state' => SpecDraftState::Pending, 'spec_draft' => '# Spec']);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('discardSpec')
        ->assertSee('Descartada')
        ->assertDontSee('Aprovar e gerar app');
});

it('edits the draft only, not the project', function (): void {
    $project = Project::factory()->create();
    $draft = Message::factory()->for($project)->assistant()->create([
        'plan_mode' => true, 'spec_state' => SpecDraftState::Pending, 'spec_draft' => "# Spec\n\n## Objetivo\nTrocas.",
    ]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('editSpec')
        ->assertSet('specDraft', "# Spec\n\n## Objetivo\nTrocas.")
        ->set('specDraft', "# Spec\n\n## Objetivo\nTrocas e devoluções.")
        ->call('saveSpec');

    expect($draft->refresh()->spec_draft)->toContain('Trocas e devoluções');
});

it('does not let viewers approve, discard or edit the draft', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $draft = Message::factory()->for($project)->assistant()->create(['plan_mode' => true, 'spec_state' => SpecDraftState::Pending, 'spec_draft' => '# Spec']);
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Chat::class, ['project' => $project])
        ->assertDontSee('Aprovar e gerar app')
        ->call('approveSpec')
        ->call('discardSpec')
        ->set('specDraft', 'Outra')
        ->call('saveSpec');

    expect($draft->refresh()->spec_state)->toBe(SpecDraftState::Pending)
        ->and($draft->spec_draft)->toBe('# Spec')
        ->and($project->messages()->count())->toBe(1);
});

it('starts a fix for the failed current build on request', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->failedBuild()->create(['source' => VersionSource::Manual]);
    $project->update(['current_version_id' => $version->id]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSee('O build da versão')
        ->call('fixBuild');

    Queue::assertPushed(GenerateChangeJob::class);
});

it('tells the person why a requested build fix was refused', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->failedBuild()->create(['source' => VersionSource::Manual]);
    $project->update(['current_version_id' => $version->id]);
    Message::factory()->for($project)->pending()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('fixBuild')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'Aguarde a resposta atual terminar.');

    Queue::assertNothingPushed();
});

it('streams the answer of a request queued by another panel', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->pending()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->dispatch('generation-queued', messageId: $answer->id)
        ->assertSet('liveMessageId', $answer->id);
});

it('does not let viewers start fixes', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Chat::class, ['project' => $project])
        ->call('fixRuntimeError', 'Error', '')
        ->call('fixBuild');

    Queue::assertNothingPushed();
});

it('narrates a running answer with the thinking line and the dot loader', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->pending()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('onGenerationUpdated', ['message_id' => $answer->id, 'status' => 'running', 'content' => '', 'activity' => 'Lendo src/App.tsx'])
        ->assertSee('Lendo src/App.tsx');
});

it('renders the agent answers as markdown, without the HTML or unsafe links a model could write', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create([
        'content' => "Adicionei o estilo **inset**:\n\n- cantos `rounded`\n- sombra\n\n<script>alert(1)</script> [link](javascript:alert(1))",
    ]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSeeHtml('<strong>inset</strong>')
        ->assertSeeHtml('<li>cantos <code>rounded</code></li>')
        ->assertDontSeeHtml('<script>alert(1)</script>')
        ->assertDontSeeHtml('href="javascript:');
});

it('keeps what people type as plain text', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['content' => 'Use **negrito** aqui']);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSee('Use **negrito** aqui')
        ->assertDontSeeHtml('<strong>negrito</strong>');
});

it('offers copy, rating and retry actions under an answer', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Crie um painel']);
    Message::factory()->for($project)->assistant()->create(['content' => 'Criei o **painel**.']);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSeeHtml(['aria-label="Copiar resposta"', 'aria-label="Resposta boa"', 'aria-label="Resposta ruim"', 'aria-label="Refazer"']);
});

it('lets viewers copy but not rate or retry', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Crie um painel']);
    Message::factory()->for($project)->assistant()->create(['content' => 'Criei o painel.']);
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Chat::class, ['project' => $project])
        ->assertSeeHtml('aria-label="Copiar resposta"')
        ->assertDontSeeHtml('aria-label="Refazer"')
        ->assertDontSeeHtml('aria-label="Resposta boa"');
});

it('retries the request of the last answer', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Crie um painel']);
    $answer = Message::factory()->for($project)->assistant()->create(['content' => 'Criei o painel.']);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('retry', $answer->id);

    Queue::assertPushed(GenerateChangeJob::class);
});

it('offers retry only on the last answer', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Primeiro']);
    $old = Message::factory()->for($project)->assistant()->create(['content' => 'Feito.']);
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Segundo']);
    Message::factory()->for($project)->assistant()->create(['content' => 'Feito de novo.']);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('retry', $old->id);

    expect($project->messages()->count())->toBe(4);
    Queue::assertNothingPushed();
});

it('lists the actions the agent took in a collapsible line, with the whole sequence in a details modal', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create([
        'content' => 'O build passou.',
        'activity' => [
            ['type' => 'text', 'text' => 'Vou examinar o formulário.'],
            ['type' => 'tool', 'name' => 'read_file', 'label' => 'Lendo src/App.tsx', 'ok' => true],
            ['type' => 'tool', 'name' => 'run_checks', 'label' => 'Rodando os testes', 'ok' => false],
            ['type' => 'text', 'text' => 'O build passou.'],
        ],
    ]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSee('2 ações executadas')
        ->assertSee('Lendo src/App.tsx')
        ->assertSee('Detalhes')
        ->assertSee('Vou examinar o formulário.')
        ->assertSee('falhou');
});

it('shows no actions line for answers without tool calls', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create(['content' => 'Oi.', 'activity' => [
        ['type' => 'text', 'text' => 'Oi.'],
        ['type' => 'step', 'input' => 10, 'output' => 2, 'cache_read' => null, 'cache_write' => null, 'reasoning' => null],
    ]]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertDontSee('ações executadas')
        ->assertDontSee('ação executada');
});

it('shows sent answers as the questions of their round over chips of the chosen options', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->questionRound([
        QuestionData::numbered(1, 'O que você quer ver → além do nome?', QuestionType::Multiple, [
            ['label' => 'Categoria e marca', 'description' => 'a', 'recommended' => true],
            ['label' => 'Preço', 'description' => 'b', 'recommended' => false],
            ['label' => 'Estoque', 'description' => 'c', 'recommended' => false],
        ]),
    ])->create();
    Message::factory()->for($project)->create([
        'user_id' => $project->owner_id,
        'kind' => MessageKind::Answers,
        'answers' => ['q1' => ['options' => ['q1o1', 'q1o2'], 'other' => 'Validade']],
        'content' => 'Respostas: …',
    ]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSeeInOrder(['O que você quer ver → além do nome?', 'Categoria e marca', 'Preço', 'Validade'])
        ->assertDontSee('Estoque');
});

it('swaps send for stop while the agent works, for people who edit', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['user_id' => $project->owner_id]);
    Message::factory()->for($project)->assistant()->pending()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSeeHtml('aria-label="Parar"')
        ->assertDontSeeHtml('aria-label="Enviar"');
});

it('stops the answer being generated', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->pending()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('stop');

    expect($answer->refresh()->status)->toBe(MessageStatus::Cancelled);
});

it('does not let viewers stop an answer', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->pending()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Chat::class, ['project' => $project])
        ->call('stop');

    expect($answer->refresh()->status)->toBe(MessageStatus::Pending);
});

it('shows a cancelled answer with its text so far and a cancelled seal', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create(['status' => MessageStatus::Cancelled, 'content' => 'Comecei a criar a página']);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSee('Comecei a criar a página')
        ->assertSee('Cancelada')
        ->assertDontSeeHtml('aria-label="Copiar resposta"');
});

it('cancels the interview from the open round, for people who edit', function (): void {
    $project = Project::factory()->create();
    $round = openRound($project);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSee('Cancelar entrevista')
        ->call('cancelInterview', $round->id)
        ->assertSee('Entrevista cancelada')
        ->assertDontSee('Enviar respostas');
});

it('does not let viewers cancel the interview', function (): void {
    $project = Project::factory()->create();
    $round = openRound($project);
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Chat::class, ['project' => $project])
        ->call('cancelInterview', $round->id);

    expect($round->refresh()->status)->toBe(MessageStatus::Completed);
});

it('offers to retry the request of a cancelled answer', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Crie um painel']);
    $cancelled = Message::factory()->for($project)->assistant()->create(['status' => MessageStatus::Cancelled, 'content' => 'Comecei...']);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSee('Refazer o pedido')
        ->call('retry', $cancelled->id);

    Queue::assertPushed(GenerateChangeJob::class);
});

it('attaches files to the next request and sends them with it', function (): void {
    Storage::fake('local');
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->set('pendingUploads', [UploadedFile::fake()->image('tela.png')])
        ->assertHasNoErrors()
        ->assertSee('tela.png')
        ->assertDispatched('project-files::changed')
        ->set('prompt', 'Faça a tela igual a esta')
        ->call('send')
        ->assertSet('attachedFileIds', []);

    $file = $project->files()->sole();
    expect($project->messages()->where('role', MessageRole::User->value)->sole()->attachments)->toBe([$file->id]);
});

it('takes a file off the request without deleting it', function (): void {
    Storage::fake('local');
    $project = Project::factory()->create();

    $component = Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->set('pendingUploads', [UploadedFile::fake()->image('tela.png')]);
    $component->call('detach', $project->files()->sole()->id)
        ->assertSet('attachedFileIds', []);

    expect($project->files()->count())->toBe(1);
});

it('shows the files a request attached, and marks a deleted one', function (): void {
    $project = Project::factory()->create();
    $file = ProjectFile::factory()->for($project)->create(['name' => 'Metas.xlsx']);
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Use a planilha', 'attachments' => [$file->id, 999]]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSee('Metas.xlsx')
        ->assertSee('Arquivo removido');
});

it('does not let viewers attach files', function (): void {
    Storage::fake('local');
    $project = Project::factory()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Chat::class, ['project' => $project])
        ->set('pendingUploads', [UploadedFile::fake()->image('tela.png')]);

    expect($project->files()->count())->toBe(0);
});

it('waits for the attached files to be read before sending', function (): void {
    Storage::fake('local');
    Queue::fake([GenerateChangeJob::class, ExtractProjectFileJob::class]);
    $project = Project::factory()->create();

    $component = Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->set('pendingUploads', [UploadedFile::fake()->image('tela.png')])
        ->assertSee('Processando')
        ->set('prompt', 'Use a planilha')
        ->call('send');

    expect($project->messages()->count())->toBe(0);

    $file = $project->files()->sole();
    $file->update(['status' => ProjectFileStatus::Ready]);
    $component->call('send');

    expect($project->messages()->where('role', MessageRole::User->value)->sole()->attachments)->toBe([$file->id]);
});

it('warns about personal data when files are attached to the request', function (): void {
    Storage::fake('local');
    Queue::fake([ExtractProjectFileJob::class]);
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertDontSee('Não envie dados pessoais de clientes')
        ->set('pendingUploads', [UploadedFile::fake()->image('tela.png')])
        ->assertSee('Não envie dados pessoais de clientes');
});

it('rates an answer up and removes the vote on a second click', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->create();

    $component = Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('rate', $answer->id, 'up');

    expect(MessageFeedback::query()->sole()->rating)->toBe(FeedbackRating::Up);

    $component->call('rate', $answer->id, 'up');

    expect(MessageFeedback::query()->count())->toBe(0);
});

it('asks why after a thumbs down and stores the reason and comment', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('rate', $answer->id, 'down')
        ->assertSet('feedbackMessageId', $answer->id)
        ->set('feedback.reason', 'not_working')
        ->set('feedback.comment', 'O botão não salva.')
        ->call('saveFeedback')
        ->assertHasNoErrors()
        ->assertSet('feedbackMessageId', null);

    $feedback = MessageFeedback::query()->sole();
    expect($feedback->rating)->toBe(FeedbackRating::Down)
        ->and($feedback->reason)->toBe(FeedbackReason::NotWorking)
        ->and($feedback->comment)->toBe('O botão não salva.');
});

it('validates the reason and the size of the comment', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('rate', $answer->id, 'down')
        ->set('feedback.reason', 'nonsense')
        ->set('feedback.comment', str_repeat('a', 1001))
        ->call('saveFeedback')
        ->assertHasErrors(['feedback.reason', 'feedback.comment']);
});

it('does not let viewers rate answers', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Chat::class, ['project' => $project])
        ->call('rate', $answer->id, 'up');

    expect(MessageFeedback::query()->count())->toBe(0);
});

it('tells an editor who became a viewer that the feedback was not saved', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->create();
    $member = ProjectMember::factory()->for($project)->create();

    $component = Livewire::actingAs($member->user)->test(Chat::class, ['project' => $project])
        ->call('rate', $answer->id, 'down');
    $member->update(['role' => ProjectRole::Viewer]);

    $component->set('feedback.reason', 'not_working')
        ->call('saveFeedback')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'Você só pode visualizar este projeto.');

    expect(MessageFeedback::query()->sole()->reason)->toBeNull();
});

it('ignores answers of other projects', function (): void {
    $project = Project::factory()->create();
    $foreign = Message::factory()->assistant()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('rate', $foreign->id, 'up');

    expect(MessageFeedback::query()->count())->toBe(0);
});

it('shows under each answer the nakanos it charged', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['user_id' => $project->owner_id]);
    $answer = Message::factory()->for($project)->assistant()->create(['content' => 'Pronto.']);
    NakanoTransaction::factory()->create(['user_id' => $project->owner_id, 'amount' => -12, 'kind' => NakanoTransactionKind::Answer, 'message_id' => $answer->id]);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSee('12 nakanos');
});

it('tells the menu to refresh the balance when an answer finishes', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->pending()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->call('onGenerationUpdated', ['message_id' => $answer->id, 'status' => 'running', 'content' => '', 'activity' => null])
        ->assertNotDispatched('nakanos-changed')
        ->call('onGenerationUpdated', ['message_id' => $answer->id, 'status' => 'completed', 'content' => 'Pronto.', 'activity' => null])
        ->assertDispatched('nakanos-changed');
});

it('offers company data in the + menu and lets the owner add a free source there', function (): void {
    $project = Project::factory()->create();
    $free = Dataset::factory()->access(SourceAccess::Free)->create(['label' => 'Feriados']);

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSeeHtml("addDataSource('dataset', {$free->id})")
        ->call('addDataSource', 'dataset', $free->id)
        ->assertDispatched(DataRequest::CHANGED);

    expect(Dataset::query()->usableBy($project)->pluck('id')->all())->toBe([$free->id]);
});

it('shows editors the company data without letting them choose', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $free = Dataset::factory()->access(SourceAccess::Free)->create();

    Livewire::actingAs($editor)->test(Chat::class, ['project' => $project])
        ->assertSee(DataAccess::ONLY_OWNER)
        ->call('addDataSource', 'dataset', $free->id);

    expect(Dataset::query()->usableBy($project)->count())->toBe(0);
});

it('checks the tagged skills in the + menu', function (): void {
    $project = Project::factory()->create();
    $skill = AgentSkill::factory()->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSeeHtml("tagSkill({$skill->id})")
        ->call('tagSkill', $skill->id)
        ->assertSeeHtml("untagSkill({$skill->id})");
});

it('lists up to eight sources per group in the + menu and links to the rest', function (): void {
    $project = Project::factory()->create();
    $sources = Dataset::factory()->access(SourceAccess::Free)->count(9)->sequence(fn ($s) => ['label' => 'Fonte '.$s->index])->create();

    Livewire::actingAs($project->owner)->test(Chat::class, ['project' => $project])
        ->assertSeeHtml("addDataSource('dataset', {$sources[7]->id})")
        ->assertDontSeeHtml("addDataSource('dataset', {$sources[8]->id})")
        ->assertSee('Ver todos (9)');
});
