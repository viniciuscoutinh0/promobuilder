<?php

declare(strict_types=1);

use App\Jobs\BuildVersionJob;
use App\Jobs\GenerateChangeJob;
use App\Livewire\Projects\Create;
use App\Models\Project;
use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function (): void {
    config()->set('promobuilder.workspaces_path', $this->path = sys_get_temp_dir().'/promobuilder-tests-'.uniqid());
    Queue::fake([BuildVersionJob::class, GenerateChangeJob::class]);
});

afterEach(function (): void {
    File::deleteDirectory($this->path);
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
    expect($project->name)->toBe('Controle de trocas nas lojas')
        ->and($project->messages()->where('role', 'user')->sole()->plan_mode)->toBeTrue();
    $component->assertRedirect(route('projects.show', $project));
    Queue::assertPushed(GenerateChangeJob::class);
});

it('sends the request without the planning mode when the switch is off', function (): void {
    Livewire::actingAs(User::factory()->creator()->create())->test(Create::class)
        ->set('planMode', false)
        ->set('prompt', 'Uma tabela de produtos')
        ->call('create');

    expect(Project::query()->sole()->messages()->where('role', 'user')->sole()->plan_mode)->toBeFalse();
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

it('creates no empty project when the daily quota is spent and says why', function (): void {
    $user = User::factory()->creator()->create(['daily_token_limit' => 10]);
    TokenUsage::factory()->for($user)->create(['input_tokens' => 10]);

    Livewire::actingAs($user)->test(Create::class)
        ->set('prompt', 'Algo sem cota')
        ->call('create')
        ->assertHasErrors('prompt')
        ->assertSee('limite diário')
        ->assertSet('prompt', 'Algo sem cota')
        ->assertNoRedirect();

    expect(Project::query()->count())->toBe(0);
    Queue::assertNotPushed(GenerateChangeJob::class);
});

it('starts creators on the new project screen and everyone else on their projects', function (): void {
    $this->actingAs(User::factory()->creator()->create())->get('/')->assertRedirect(route('projects.create'));
    $this->actingAs(User::factory()->create())->get('/')->assertRedirect(route('projects.index'));
});

it('lists the examples in the plus menu of the request field', function (): void {
    Livewire::actingAs(User::factory()->creator()->create())->test(Create::class)
        ->assertSeeHtml('aria-label="Mais ações"')
        ->assertSee('Começar de um exemplo')
        ->assertSeeHtml('aria-label="Criar projeto"');
});
