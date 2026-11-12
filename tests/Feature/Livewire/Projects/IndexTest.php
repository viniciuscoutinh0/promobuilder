<?php

declare(strict_types=1);

use App\Jobs\BuildVersionJob;
use App\Jobs\GenerateChangeJob;
use App\Livewire\Projects\Index;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('lists the user\'s projects only', function (): void {
    $user = User::factory()->create();
    Project::factory()->for($user, 'owner')->create(['name' => 'Meu Painel']);
    Project::factory()->create(['name' => 'Projeto Alheio']);

    Livewire::actingAs($user)->test(Index::class)
        ->assertSee('Meu Painel')
        ->assertDontSee('Projeto Alheio');
});

it('creates a project with a first prompt and opens it', function (): void {
    config()->set('promobuilder.workspaces_path', $path = sys_get_temp_dir().'/promobuilder-tests-'.uniqid());
    Queue::fake([BuildVersionJob::class, GenerateChangeJob::class]);
    $user = User::factory()->creator()->create();

    $component = Livewire::actingAs($user)->test(Index::class)
        ->set('form.name', 'Controle de Estoque')
        ->set('form.prompt', 'Uma tabela de produtos com filtro')
        ->call('create');

    $project = Project::query()->where('name', 'Controle de Estoque')->sole();
    $component->assertRedirect(route('projects.show', $project));
    Queue::assertPushed(GenerateChangeJob::class);
    File::deleteDirectory($path);
});

it('validates the project name', function (): void {
    Livewire::actingAs(User::factory()->creator()->create())->test(Index::class)
        ->set('form.name', '')
        ->call('create')
        ->assertHasErrors(['form.name' => 'required']);
});

it('does not let users without permission create projects', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Index::class)
        ->assertDontSee('Novo projeto')
        ->set('form.name', 'Teste')
        ->call('create')
        ->assertNoRedirect();

    expect(Project::query()->count())->toBe(0);
});
