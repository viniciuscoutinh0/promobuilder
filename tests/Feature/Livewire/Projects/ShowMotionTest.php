<?php

declare(strict_types=1);

use App\Enums\BuildStatus;
use App\Enums\MessageKind;
use App\Jobs\GenerateChangeJob;
use App\Livewire\Projects\Show;
use App\Models\Message;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Version;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('narrates a running answer with the thinking line and the dot loader', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->pending()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('onGenerationUpdated', ['message_id' => $answer->id, 'status' => 'running', 'content' => '', 'activity' => 'Lendo src/App.tsx'])
        ->assertSeeHtml('class="t-think')
        ->assertSeeHtml('data-text="Lendo src/App.tsx…"')
        ->assertSeeHtml('class="t-matrix');
});

it('streams the answer text into a block that animates only the new words', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->pending()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('x-data="streamText"');
});

it('lights the border beam on the composer only while the agent works', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('t-beam')
        ->assertDontSeeHtml('data-beam-active');

    Message::factory()->for($project)->assistant()->pending()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('data-beam-active');
});

it('enters only the messages that arrive after the page opened', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['content' => 'Oi']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('x-data="{ ready: false }"')
        ->assertSeeHtml('x-init="if (ready) $el.classList.add(\'t-enter\')"');
});

it('slides between the steps of the questionnaire and draws the check of a chosen option', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create([
        'content' => 'Antes de começar, preciso de algumas respostas.',
        'questions' => [['id' => 'q1', 'title' => 'Quem usa o app?', 'type' => 'single', 'options' => [
            ['id' => 'q1o1', 'label' => 'Funcionários', 'description' => 'Só funcionários.', 'recommended' => true],
            ['id' => 'q1o2', 'label' => 'Toda a empresa', 'description' => 'Qualquer login.', 'recommended' => false],
        ]]],
    ]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('class="t-page-slide')
        ->assertSeeHtml('t-page')
        ->assertSeeHtml(':inert="step !== index"')
        ->assertSeeHtml('t-check')
        ->assertSeeHtml(':aria-checked="isChosen(option.id)"');
});

it('holds a skeleton over the preview until the project has its first build', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->pendingBuild()->create();
    $project->update(['current_version_id' => $version->id]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('t-skel-skeleton')
        ->assertSeeHtml('class="t-skel h-full"')
        ->assertSeeHtml('built: false');
});

it('keeps the built preview visible with a shimmer bar while a new build runs', function (): void {
    $project = Project::factory()->create();
    Version::factory()->for($project)->create();
    $building = Version::factory()->for($project)->pendingBuild()->create();
    $project->update(['current_version_id' => $building->id]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('class="t-skel h-full is-revealed"')
        ->assertSeeHtml('built: true')
        ->assertSeeHtml('t-build-bar');

    $building->update(['build_status' => BuildStatus::Succeeded]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertDontSeeHtml('t-build-bar');
});

it('marks the current version in the versions menu', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create(['summary' => 'Página inicial']);
    $project->update(['current_version_id' => $version->id]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('data-current-version');
});

it('keeps the project name readable next to icon actions with tooltips', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('aria-label="Versões"')
        ->assertSee('Dados da empresa');
});

it('renames the project from the project menu', function (): void {
    $project = Project::factory()->create(['name' => 'Controle de trocas de produtos']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSee('Renomear')
        ->assertSee('Dados da empresa')
        ->set('newName', 'Trocas nas lojas')
        ->call('rename')
        ->assertHasNoErrors();

    expect($project->refresh()->name)->toBe('Trocas nas lojas');
});

it('asks for a name and keeps viewers from renaming', function (): void {
    $project = Project::factory()->create(['name' => 'Trocas']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->set('newName', ' ')
        ->call('rename')
        ->assertHasErrors(['newName' => 'required']);

    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;
    Livewire::actingAs($viewer)->test(Show::class, ['project' => $project])
        ->assertDontSee('Renomear')
        ->set('newName', 'Outro')
        ->call('rename');

    expect($project->refresh()->name)->toBe('Trocas');
});

it('puts the canvas views, the page address and publishing in the canvas toolbar', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('aria-label="Preview"')
        ->assertSeeHtml('aria-label="Código"')
        ->assertSeeHtml('aria-label="Endereço da página"')
        ->assertSeeHtml('aria-label="Abrir em nova aba"')
        ->assertSeeHtml('data-canvas-panel');
});

it('keys the streaming block apart from the finished answer so the answer text replaces it', function (): void {
    $project = Project::factory()->create();
    $running = Message::factory()->for($project)->assistant()->pending()->create();
    $done = Message::factory()->for($project)->assistant()->create(['content' => 'Pronto.']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('wire:key="running-'.$running->id.'"')
        ->assertSeeHtml('wire:key="answer-'.$done->id.'"');
});

it('renders the agent answers as markdown, without the HTML or unsafe links a model could write', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create([
        'content' => "Adicionei o estilo **inset**:\n\n- cantos `rounded`\n- sombra\n\n<script>alert(1)</script> [link](javascript:alert(1))",
    ]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('<strong>inset</strong>')
        ->assertSeeHtml('<li>cantos <code>rounded</code></li>')
        ->assertDontSeeHtml('<script>alert(1)</script>')
        ->assertDontSeeHtml('href="javascript:');
});

it('keeps what people type as plain text', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['content' => 'Use **negrito** aqui']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSee('Use **negrito** aqui')
        ->assertDontSeeHtml('<strong>negrito</strong>');
});

it('offers copy, rating and retry actions under an answer, in that order', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Crie um painel']);
    Message::factory()->for($project)->assistant()->create(['content' => 'Criei o **painel**.']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtmlInOrder(['aria-label="Copiar resposta"', 'aria-label="Resposta boa"', 'aria-label="Resposta ruim"', 'aria-label="Refazer"']);
});

it('lets viewers copy but not rate or retry', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Crie um painel']);
    Message::factory()->for($project)->assistant()->create(['content' => 'Criei o painel.']);
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('aria-label="Copiar resposta"')
        ->assertDontSeeHtml('aria-label="Refazer"')
        ->assertDontSeeHtml('aria-label="Resposta boa"');
});

it('retries the request of the last answer', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Crie um painel']);
    $answer = Message::factory()->for($project)->assistant()->create(['content' => 'Criei o painel.']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('retry', $answer->id);

    expect($project->messages()->where('role', 'user')->latest('id')->first()->content)->toBe('Crie um painel')
        ->and($project->messages()->where('role', 'user')->count())->toBe(2);
    Queue::assertPushed(GenerateChangeJob::class);
});

it('offers retry only on the last answer', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Primeiro']);
    $old = Message::factory()->for($project)->assistant()->create(['content' => 'Feito.']);
    Message::factory()->for($project)->create(['user_id' => $project->owner_id, 'content' => 'Segundo']);
    Message::factory()->for($project)->assistant()->create(['content' => 'Feito de novo.']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('retry', $old->id);

    expect($project->messages()->count())->toBe(4);
    Queue::assertNothingPushed();
});

it('gives the chat field a plus menu, the Planejar pill and a round send button', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtmlInOrder(['aria-label="Mais ações"', 'aria-label="Planejar"', 'aria-label="Enviar"'])
        ->assertSee('Dados da empresa')
        ->assertDontSeeHtml('aria-label="Ditar pedido"')
        ->assertDontSeeHtml('wire:click="editSpec"');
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

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSee('2 ações executadas')
        ->assertSee('Lendo src/App.tsx')
        ->assertSee('Detalhes')
        ->assertSee('Vou examinar o formulário.')
        ->assertSee('falhou');
});

it('shows no actions line for answers without tool calls', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create(['content' => 'Oi.']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertDontSee('ações executadas')
        ->assertDontSee('ação executada');
});

it('shows sent answers as questions over chips of the chosen options', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create([
        'user_id' => $project->owner_id,
        'kind' => MessageKind::Answers,
        'answers' => ['q1' => ['options' => ['q1o1'], 'other' => null]],
        'content' => "Respostas:\n- O que você quer ver → além do nome? → Categoria e marca; Preço; Outro: Validade",
    ]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('<dt class="text-xs text-zinc-500 dark:text-zinc-400">O que você quer ver → além do nome?</dt>')
        ->assertSeeHtml('shadow-xs dark:bg-zinc-800 dark:text-zinc-100">Categoria e marca</span>')
        ->assertSeeHtml('dark:text-zinc-100">Preço</span>')
        ->assertSeeHtml('border-dashed');
});
