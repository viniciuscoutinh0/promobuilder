<?php

declare(strict_types=1);

use App\Actions\Chat\SendMessage;
use App\Actions\Versions\RecordVersion;
use App\Data\Chat\ChatRequestData;
use App\Enums\BuildStatus;
use App\Enums\VersionSource;
use App\Jobs\BuildVersionJob;
use App\Jobs\GenerateChangeJob;
use App\Livewire\Projects\Canvas;
use App\Livewire\Projects\Chat;
use App\Livewire\Projects\VisualEdit;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->workspacesPath = sys_get_temp_dir().'/promobuilder-tests-'.uniqid();
    config()->set('promobuilder.workspaces_path', $this->workspacesPath);
    config()->set('services.builder.url', 'http://builder.test');
    Queue::fake([BuildVersionJob::class, GenerateChangeJob::class]);
    $this->project = Project::factory()->create();
    $version = app(RecordVersion::class)->handle($this->project, app(ProjectWorkspace::class)->initialize($this->project), VersionSource::Template);
    $version->update(['build_status' => BuildStatus::Succeeded]);
    $this->project->refresh();
    Http::fake([
        'builder.test/visual/inspect' => Http::response(['ok' => true, 'element' => [
            'tag' => 'h1', 'text' => 'Seu app começa aqui', 'classEditable' => true, 'className' => 'mb-4 text-4xl', 'snippet' => '<h1>Seu app começa aqui</h1>',
        ]]),
        'builder.test/visual/apply' => Http::response(['ok' => true, 'source' => "export default () => <h1>Pedidos</h1>;\n"]),
    ]);
});

afterEach(function (): void {
    File::deleteDirectory($this->workspacesPath);
});

it('is part of the project page for editors', function (): void {
    Livewire::actingAs($this->project->owner)->test(Canvas::class, ['project' => $this->project])
        ->assertSeeLivewire(VisualEdit::class);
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
    expect($this->project->versions()->count())->toBe(2);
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

    expect($this->project->messages()->where('role', 'user')->sole()->content)->toContain('Transforme em um card com sombra');
});

it('does not let viewers edit', function (): void {
    $viewer = ProjectMember::factory()->viewer()->for($this->project)->create()->user;

    Livewire::actingAs($viewer)->test(VisualEdit::class, ['project' => $this->project])
        ->call('select', 'src/pages/Index.tsx:5:6', 1)
        ->assertSet('src', null);

    Http::assertNothingSent();
});

it('tells the user to wait while the preview is being built', function (): void {
    $this->project->currentVersion()->update(['build_status' => BuildStatus::Building]);

    Livewire::actingAs($this->project->owner)->test(VisualEdit::class, ['project' => $this->project])
        ->call('select', 'src/pages/Index.tsx:5:6', 1)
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
        ->assertSet('src', null);

    Http::assertNothingSent();
});

it('streams the answer of a prompt sent from the visual panel', function (): void {
    $answer = app(SendMessage::class)->handle($this->project, $this->project->owner, ChatRequestData::typed('Mude o título'));

    Livewire::actingAs($this->project->owner)->test(Chat::class, ['project' => $this->project])
        ->dispatch('generation-queued', messageId: $answer->id)
        ->assertSet('liveMessageId', $answer->id);
});
