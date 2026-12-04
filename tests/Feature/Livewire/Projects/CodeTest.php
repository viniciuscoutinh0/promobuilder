<?php

declare(strict_types=1);

use App\Enums\MessageStatus;
use App\Exceptions\Chat\GenerationInProgress;
use App\Jobs\BuildVersionJob;
use App\Livewire\Projects\Code;
use App\Models\Message;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    Queue::fake([BuildVersionJob::class]);
    $this->project = projectFromTemplate();
});

it('lists the project files', function (): void {
    Livewire::actingAs($this->project->owner)->test(Code::class, ['project' => $this->project])
        ->assertSee('src/App.tsx');
});

it('opens a file in the editor', function (): void {
    Livewire::actingAs($this->project->owner)->test(Code::class, ['project' => $this->project])
        ->call('open', 'src/pages/Index.tsx')
        ->assertSet('path', 'src/pages/Index.tsx')
        ->assertDispatched('code-open', fn (string $name, array $params): bool => str_contains($params['content'], 'const Index')
            && $params['read_only'] === false
            && $params['language'] === 'typescript');
});

it('does not open binary files, which would break the page', function (): void {
    Livewire::actingAs($this->project->owner)->test(Code::class, ['project' => $this->project])
        ->call('open', 'public/brand/icone.png')
        ->assertNotDispatched('code-open')
        ->assertDispatched('toast-show');
});

it('opens protected files read-only', function (): void {
    Livewire::actingAs($this->project->owner)->test(Code::class, ['project' => $this->project])
        ->call('open', 'package.json')
        ->assertDispatched('code-open', fn (string $name, array $params): bool => $params['read_only'] === true && $params['language'] === 'json');
});

it('saves an edit as a new version', function (): void {
    Livewire::actingAs($this->project->owner)->test(Code::class, ['project' => $this->project])
        ->call('open', 'src/pages/Index.tsx')
        ->call('save', 'src/pages/Index.tsx', 'export default () => null;')
        ->assertDispatched('code-saved');
});

it('does not let viewers save', function (): void {
    $viewer = ProjectMember::factory()->viewer()->for($this->project)->create()->user;

    Livewire::actingAs($viewer)->test(Code::class, ['project' => $this->project])
        ->call('save', 'src/pages/Index.tsx', 'hacked')
        ->assertNotDispatched('code-saved');

    expect($this->project->versions()->count())->toBe(1);
});

it('does not save while the agent is working', function (): void {
    Message::factory()->for($this->project)->pending()->create(['status' => MessageStatus::Running]);

    Livewire::actingAs($this->project->owner)->test(Code::class, ['project' => $this->project])
        ->call('save', 'src/pages/Index.tsx', 'x')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === (new GenerationInProgress)->notice())
        ->assertNotDispatched('code-saved');
});

it('denies people outside the project', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Code::class, ['project' => $this->project])
        ->assertForbidden();
});

it('refuses to open files above the size limit', function (): void {
    config()->set('promobuilder.max_file_bytes', 100);

    Livewire::actingAs($this->project->owner)->test(Code::class, ['project' => $this->project])
        ->call('open', 'package-lock.json')
        ->assertNotDispatched('code-open');
});

it('groups the files by folder so long paths stay readable', function (): void {
    Livewire::actingAs($this->project->owner)->test(Code::class, ['project' => $this->project])
        ->assertSeeInOrder(['src/components/ui', 'button.tsx']);
});
