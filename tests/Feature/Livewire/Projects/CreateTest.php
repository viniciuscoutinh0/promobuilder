<?php

declare(strict_types=1);

use App\Enums\MessageRole;
use App\Enums\ProjectKind;
use App\Enums\SourceAccess;
use App\Jobs\BuildVersionJob;
use App\Jobs\GenerateChangeJob;
use App\Livewire\Projects\Create;
use App\Models\AgentSkill;
use App\Models\Dataset;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    Queue::fake([BuildVersionJob::class, GenerateChangeJob::class]);
});

it('greets the person and offers suggestions', function (): void {
    $user = User::factory()->creator()->create(['name' => 'Ana Souza']);

    $this->actingAs($user)->get(route('projects.create'))
        ->assertOk()
        ->assertSee('Vamos criar algo, Ana')
        ->assertSee('Ferramenta interna');
});

it('creates the project from the request, in the planning mode, and opens it', function (): void {
    $user = User::factory()->creator()->create();

    $component = Livewire::actingAs($user)->test(Create::class)
        ->assertSet('planMode', true)
        ->set('prompt', 'Quero um app de controle de trocas nas lojas')
        ->call('create');

    $project = Project::query()->sole();
    expect($project->messages()->where('role', MessageRole::User->value)->sole()->plan_mode)->toBeTrue();
    $component->assertRedirect(route('projects.show', $project));
});

it('sends the tagged skills with the first request', function (): void {
    $skill = AgentSkill::factory()->create();

    Livewire::actingAs(User::factory()->creator()->create())->test(Create::class)
        ->call('tagSkill', $skill->id)
        ->set('prompt', 'Quero um app de trocas')
        ->call('create');

    expect(Project::query()->sole()->messages()->where('role', MessageRole::User->value)->sole()->skills)->toBe([$skill->id]);
});

it('sends the request without the planning mode when the switch is off', function (): void {
    Livewire::actingAs(User::factory()->creator()->create())->test(Create::class)
        ->set('planMode', false)
        ->set('prompt', 'Uma tabela de produtos')
        ->call('create');

    expect(Project::query()->sole()->messages()->where('role', MessageRole::User->value)->sole()->plan_mode)->toBeFalse();
});

it('asks for a request before creating', function (): void {
    Livewire::actingAs(User::factory()->creator()->create())->test(Create::class)
        ->set('prompt', '  ')
        ->call('create')
        ->assertHasErrors(['prompt' => 'required']);

    expect(Project::query()->count())->toBe(0);
});

it('does not let users without permission create projects', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Create::class)
        ->assertSee('Peça ao administrador')
        ->set('prompt', 'Algo')
        ->call('create')
        ->assertNoRedirect();

    expect(Project::query()->count())->toBe(0);
});

it('creates no empty project when the person has no nakanos and says why', function (): void {
    $user = User::factory()->creator()->create(['nakanos' => 0]);

    Livewire::actingAs($user)->test(Create::class)
        ->set('prompt', 'Algo sem nakanos')
        ->call('create')
        ->assertHasErrors('prompt')
        ->assertSee('Seus nakanos acabaram')
        ->assertSet('prompt', 'Algo sem nakanos')
        ->assertNoRedirect();
});

it('attaches files on the new project screen and sends them with the first request', function (): void {
    Storage::fake('local');
    $user = User::factory()->creator()->create();

    Livewire::actingAs($user)->test(Create::class)
        ->assertSee('Anexar arquivo')
        ->set('pendingUploads', [UploadedFile::fake()->createWithContent('lojas.csv', "loja\nCentro\n")])
        ->assertHasNoErrors()
        ->assertSee('lojas.csv')
        ->assertSee('Não envie dados pessoais de clientes')
        ->set('prompt', 'Um painel com a planilha anexada')
        ->call('create');

    $project = Project::query()->sole();
    expect($project->messages()->where('role', MessageRole::User->value)->sole()->attachments)->toBe([$project->files()->sole()->id]);
});

it('keeps adding files across uploads and takes one off before creating the project', function (): void {
    // Livewire names a temporary upload with random letters and the extension ("…a.csv"), so the
    // names carry a hyphen, which those names never hold.
    Livewire::actingAs(User::factory()->creator()->create())->test(Create::class)
        ->set('pendingUploads', [UploadedFile::fake()->createWithContent('trocas-centro.csv', "x\n1\n")])
        ->set('pendingUploads', [UploadedFile::fake()->createWithContent('vendas-sul.csv', "y\n2\n")])
        ->assertSee('trocas-centro.csv')
        ->call('detach', 0)
        ->assertDontSee('trocas-centro.csv')
        ->assertSee('vendas-sul.csv');
});

it('refuses old Office formats on the new project screen', function (): void {
    Livewire::actingAs(User::factory()->creator()->create())->test(Create::class)
        ->set('pendingUploads', [UploadedFile::fake()->create('briefing.doc', 10, 'application/msword')])
        ->assertHasErrors('pendingUploads.0');
});

it('does not take attachments from users without permission to create projects', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Create::class)
        ->set('pendingUploads', [UploadedFile::fake()->createWithContent('a.csv', "x\n1\n")])
        ->assertForbidden();
});

it('does not let users without permission take attachments off', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Create::class)
        ->call('detach', 0)
        ->assertForbidden();
});

it('tells why an attachment was refused when the project is created', function (): void {
    Storage::fake('local');
    config()->set('promobuilder.files.max_project_mb', 0);

    Livewire::actingAs(User::factory()->creator()->create())->test(Create::class)
        ->set('pendingUploads', [UploadedFile::fake()->createWithContent('lojas.csv', "loja\nCentro\n")])
        ->set('prompt', 'Um app')
        ->call('create')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => str_starts_with($params['slots']['text'], 'lojas.csv: o projeto não tem mais espaço'));
});

it('creates a presentation when the person picks it', function (): void {
    $user = User::factory()->creator()->create();

    Livewire::actingAs($user)->test(Create::class)
        ->assertSet('kind', ProjectKind::App->value)
        ->set('kind', ProjectKind::Deck->value)
        ->set('prompt', 'Resultado semanal de vendas por loja')
        ->call('create');

    expect(Project::query()->sole()->kind)->toBe(ProjectKind::Deck);
});

it('offers presentation suggestions once the person picks a presentation', function (): void {
    $user = User::factory()->creator()->create();

    Livewire::actingAs($user)->test(Create::class)
        ->assertSee('Ferramenta interna')
        ->set('kind', ProjectKind::Deck->value)
        ->assertSee('Resultado do mês')
        ->assertDontSee('Ferramenta interna');
});

it('refuses a kind of project that does not exist', function (): void {
    $user = User::factory()->creator()->create();

    Livewire::actingAs($user)->test(Create::class)
        ->set('kind', 'planilha')
        ->set('prompt', 'Algo')
        ->call('create')
        ->assertHasErrors('kind');

    expect(Project::query()->count())->toBe(0);
});

it('adds the free company data tagged before the project exists', function (): void {
    $free = Dataset::factory()->access(SourceAccess::Free)->create(['label' => 'Feriados']);
    $other = Dataset::factory()->access(SourceAccess::Free)->create(['label' => 'Lojas']);

    Livewire::actingAs(User::factory()->creator()->create())->test(Create::class)
        ->assertSeeHtml("tagDataSource('dataset', {$free->id})")
        ->call('tagDataSource', 'dataset', $free->id)
        ->call('tagDataSource', 'dataset', $other->id)
        ->call('tagDataSource', 'dataset', $other->id)
        ->assertSeeHtml('aria-label="Tirar Feriados do projeto"')
        ->assertDontSeeHtml('aria-label="Tirar Lojas do projeto"')
        ->set('prompt', 'Quero um app de escala nos feriados')
        ->call('create');

    expect(Dataset::query()->usableBy(Project::query()->sole())->pluck('id')->all())->toBe([$free->id]);
});

it('offers to ask for restricted company data before the project exists', function (): void {
    $restricted = Dataset::factory()->create();

    Livewire::actingAs(User::factory()->creator()->create())->test(Create::class)
        ->assertSeeHtml("request-data-access', { type: 'dataset', id: {$restricted->id} }");
});

it('tells when tagged company data was restricted before the project was created', function (): void {
    $free = Dataset::factory()->access(SourceAccess::Free)->create(['label' => 'Feriados']);

    $page = Livewire::actingAs(User::factory()->creator()->create())->test(Create::class)
        ->call('tagDataSource', 'dataset', $free->id);
    $free->update(SourceAccess::Approval->flags());

    $page->set('prompt', 'Quero um app de escala')
        ->call('create')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'Feriados não pôde entrar no projeto.');

    expect(Dataset::query()->usableBy(Project::query()->sole())->count())->toBe(0);
});

it('unfolds the rest of a group in place on the new project screen', function (): void {
    $sources = Dataset::factory()->access(SourceAccess::Free)->count(9)->sequence(fn ($s) => ['label' => 'Fonte '.$s->index])->create();

    Livewire::actingAs(User::factory()->creator()->create())->test(Create::class)
        ->assertSeeHtml("tagDataSource('dataset', {$sources[8]->id})")
        ->assertSee('Mostrar todos (9)');
});

it('makes a presentation from an app the person edits, named on the screen', function (): void {
    $user = User::factory()->creator()->create();
    $app = Project::factory()->create(['owner_id' => $user->id, 'name' => 'Pedidos de compra']);

    $component = Livewire::actingAs($user)->withQueryParams(['from' => $app->public_id])->test(Create::class)
        ->assertSet('kind', ProjectKind::Deck->value)
        ->assertSee('Dados do app Pedidos de compra')
        ->set('prompt', 'Resultado dos pedidos do mês')
        ->call('create');

    $deck = Project::query()->where('kind', ProjectKind::Deck)->sole();
    expect($deck->source_app_id)->toBe($app->id);
    $component->assertRedirect(route('projects.show', $deck));
});

it('ignores an app the person does not edit', function (): void {
    $user = User::factory()->creator()->create();
    $app = Project::factory()->create(['name' => 'Pedidos de compra']);

    Livewire::actingAs($user)->withQueryParams(['from' => $app->public_id])->test(Create::class)
        ->assertDontSee('Pedidos de compra')
        ->set('kind', ProjectKind::Deck->value)
        ->set('prompt', 'Resultado')
        ->call('create');

    expect(Project::query()->where('kind', ProjectKind::Deck)->sole()->source_app_id)->toBeNull();
});

it('drops the app when the person takes it off', function (): void {
    $user = User::factory()->creator()->create();
    $app = Project::factory()->create(['owner_id' => $user->id, 'name' => 'Pedidos de compra']);

    Livewire::actingAs($user)->withQueryParams(['from' => $app->public_id])->test(Create::class)
        ->call('forgetSourceApp')
        ->assertSet('from', '')
        ->assertDontSee('Dados do app Pedidos de compra')
        ->set('prompt', 'Resultado')
        ->call('create');

    expect(Project::query()->where('kind', ProjectKind::Deck)->sole()->source_app_id)->toBeNull();
});

it('makes a plain app when the person switches to an app', function (): void {
    $user = User::factory()->creator()->create();
    $app = Project::factory()->create(['owner_id' => $user->id]);

    Livewire::actingAs($user)->withQueryParams(['from' => $app->public_id])->test(Create::class)
        ->set('kind', ProjectKind::App->value)
        ->set('prompt', 'Outro app')
        ->call('create')
        ->assertHasNoErrors();

    expect(Project::query()->whereNotNull('source_app_id')->exists())->toBeFalse();
});
