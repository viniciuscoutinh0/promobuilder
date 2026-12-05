<?php

declare(strict_types=1);

use App\Enums\BuildStatus;
use App\Jobs\BuildVersionJob;
use App\Jobs\GenerateChangeJob;
use App\Livewire\Projects\VisualEdit;
use App\Models\ProjectMember;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    config()->set('services.builder.url', 'http://builder.test');
    Queue::fake([BuildVersionJob::class, GenerateChangeJob::class]);
    $this->project = projectFromTemplate();
    $this->project->currentVersion->update(['build_status' => BuildStatus::Succeeded]);
    Http::fake([
        'builder.test/visual/inspect' => Http::response(['ok' => true, 'element' => [
            'tag' => 'h1', 'text' => 'Seu app começa aqui', 'classEditable' => true, 'className' => 'mb-4 text-4xl', 'snippet' => '<h1>Seu app começa aqui</h1>',
        ]]),
        'builder.test/visual/apply' => Http::response(['ok' => true, 'source' => "export default () => <h1>Pedidos</h1>;\n"]),
    ]);
});

it('shows what can be edited in the picked element', function (): void {
    Livewire::actingAs($this->project->owner)->test(VisualEdit::class, ['project' => $this->project])
        ->call('select', 'src/pages/Index.tsx:5:6', 1)
        ->assertSet('tag', 'h1')
        ->assertSet('text', 'Seu app começa aqui')
        ->assertSet('className', 'mb-4 text-4xl')
        ->assertSee('src/pages/Index.tsx');
});

it('ignores marks that do not point at project components', function (): void {
    Livewire::actingAs($this->project->owner)->test(VisualEdit::class, ['project' => $this->project])
        ->call('select', '../../etc/passwd.tsx:1:0', 1)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'Esse elemento não vem do código do projeto.')
        ->assertSet('src', null);

    Http::assertNothingSent();
});

it('saves only the fields that changed', function (): void {
    Livewire::actingAs($this->project->owner)->test(VisualEdit::class, ['project' => $this->project])
        ->call('select', 'src/pages/Index.tsx:5:6', 1)
        ->set('text', 'Pedidos')
        ->call('apply')
        ->assertHasNoErrors()
        ->assertSet('src', null);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/visual/apply')
        && $request['text'] === 'Pedidos'
        && ! array_key_exists('className', $request->data()));
});

it('rejects classes that could break out of the attribute', function (): void {
    Livewire::actingAs($this->project->owner)->test(VisualEdit::class, ['project' => $this->project])
        ->call('select', 'src/pages/Index.tsx:5:6', 1)
        ->set('className', 'x" onClick="alert(1)')
        ->call('apply')
        ->assertHasErrors(['className']);
});

it('sends other changes to the chat', function (): void {
    Livewire::actingAs($this->project->owner)->test(VisualEdit::class, ['project' => $this->project])
        ->call('select', 'src/pages/Index.tsx:5:6', 1)
        ->set('instruction', 'Transforme em um card com sombra')
        ->call('ask')
        ->assertDispatched('generation-queued')
        ->assertSet('src', null);
});

it('does not let viewers edit', function (): void {
    $viewer = ProjectMember::factory()->viewer()->for($this->project)->create()->user;

    Livewire::actingAs($viewer)->test(VisualEdit::class, ['project' => $this->project])
        ->call('select', 'src/pages/Index.tsx:5:6', 1)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'Você só pode visualizar este projeto.')
        ->assertSet('src', null);

    Http::assertNothingSent();
});

it('tells the user to wait while the preview is being built', function (): void {
    $this->project->currentVersion()->update(['build_status' => BuildStatus::Building]);

    Livewire::actingAs($this->project->owner)->test(VisualEdit::class, ['project' => $this->project])
        ->call('select', 'src/pages/Index.tsx:5:6', 1)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'Aguarde o preview terminar de gerar e escolha o elemento de novo.')
        ->assertSet('src', null);
});

it('reacts to the element picked in the preview', function (): void {
    Livewire::actingAs($this->project->owner)->test(VisualEdit::class, ['project' => $this->project])
        ->dispatch('visual-element-selected', src: 'src/pages/Index.tsx:5:6', version: 1)
        ->assertSet('tag', 'h1');
});

it('ignores a pick made in a preview of an older version', function (): void {
    Livewire::actingAs($this->project->owner)->test(VisualEdit::class, ['project' => $this->project])
        ->call('select', 'src/pages/Index.tsx:5:6', 0)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'Aguarde o preview terminar de gerar e escolha o elemento de novo.')
        ->assertSet('src', null);

    Http::assertNothingSent();
});
