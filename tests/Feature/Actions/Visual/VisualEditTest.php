<?php

declare(strict_types=1);

use App\Actions\Versions\RecordVersion;
use App\Actions\Visual\ApplyVisualEdit;
use App\Actions\Visual\AskAiAboutElement;
use App\Actions\Visual\InspectElement;
use App\Data\Visual\VisualElementData;
use App\Data\Visual\VisualTargetData;
use App\Enums\BuildStatus;
use App\Enums\MessageStatus;
use App\Enums\VersionSource;
use App\Exceptions\Chat\GenerationInProgress;
use App\Exceptions\Visual\PreviewOutdated;
use App\Jobs\BuildVersionJob;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->workspacesPath = sys_get_temp_dir().'/promobuilder-tests-'.uniqid();
    config()->set('promobuilder.workspaces_path', $this->workspacesPath);
    config()->set('services.builder.url', 'http://builder.test');
    Queue::fake([BuildVersionJob::class, GenerateChangeJob::class]);
    $this->project = Project::factory()->create();
    $this->workspace = app(ProjectWorkspace::class);
    $version = app(RecordVersion::class)->handle($this->project, $this->workspace->initialize($this->project), VersionSource::Template);
    $version->update(['build_status' => BuildStatus::Succeeded]);
    $this->project->refresh();
    $this->target = VisualTargetData::fromSrc('src/pages/Index.tsx:5:6');
});

afterEach(function (): void {
    File::deleteDirectory($this->workspacesPath);
});

it('describes the element from the current source of the file', function (): void {
    Http::fake(['builder.test/visual/inspect' => Http::response(['ok' => true, 'element' => [
        'tag' => 'h1', 'text' => 'Olá', 'classEditable' => true, 'className' => 'text-xl', 'snippet' => '<h1>Olá</h1>',
    ]])]);

    $element = app(InspectElement::class)->handle($this->project, $this->target, 1);

    expect($element->tag)->toBe('h1')->and($element->versionId)->toBe($this->project->current_version_id);
    Http::assertSent(fn (Request $request): bool => $request['source'] === $this->workspace->readFile($this->project, 'src/pages/Index.tsx'));
});

it('refuses to inspect while the preview is behind the code', function (): void {
    $this->project->currentVersion()->update(['build_status' => BuildStatus::Pending]);

    expect(fn () => app(InspectElement::class)->handle($this->project, $this->target, 1))->toThrow(PreviewOutdated::class);
});

it('refuses an element picked in a preview of another version', function (): void {
    Http::fake();

    expect(fn () => app(InspectElement::class)->handle($this->project, $this->target, 7))->toThrow(PreviewOutdated::class);
    Http::assertNothingSent();
});

it('refuses the edit when the file changed while the builder worked', function (): void {
    Http::fake(['builder.test/visual/apply' => function () {
        $this->workspace->writeFile($this->project, 'src/pages/Index.tsx', "export default () => <p>Outro</p>;\n");

        return Http::response(['ok' => true, 'source' => "export default () => <h1>Novo</h1>;\n"]);
    }]);

    expect(fn () => app(ApplyVisualEdit::class)->handle($this->project, $this->project->owner, $this->target, $this->project->current_version_id, 'Novo', null))
        ->toThrow(PreviewOutdated::class);
    expect($this->project->versions()->count())->toBe(1);
});

it('saves the edit as a visual version and rebuilds', function (): void {
    Http::fake(['builder.test/visual/apply' => Http::response(['ok' => true, 'source' => "export default () => <h1>Novo</h1>;\n"])]);

    $version = app(ApplyVisualEdit::class)->handle($this->project, $this->project->owner, $this->target, $this->project->current_version_id, 'Novo', 'text-3xl');

    expect($version->source)->toBe(VersionSource::Visual)
        ->and($version->summary)->toBe('Edição visual em src/pages/Index.tsx')
        ->and($this->project->refresh()->current_version_id)->toBe($version->id)
        ->and($this->workspace->readFile($this->project, 'src/pages/Index.tsx'))->toBe("export default () => <h1>Novo</h1>;\n");
    Queue::assertPushed(BuildVersionJob::class);
    Http::assertSent(fn (Request $request): bool => $request['text'] === 'Novo' && $request['className'] === 'text-3xl');
});

it('does not create a version when nothing changed', function (): void {
    $source = $this->workspace->readFile($this->project, 'src/pages/Index.tsx');
    Http::fake(['builder.test/visual/apply' => Http::response(['ok' => true, 'source' => $source])]);

    expect(app(ApplyVisualEdit::class)->handle($this->project, $this->project->owner, $this->target, $this->project->current_version_id, null, 'x'))->toBeNull();
});

it('refuses to edit while the AI is changing the project', function (): void {
    Message::factory()->for($this->project)->create(['status' => MessageStatus::Running]);

    expect(fn () => app(ApplyVisualEdit::class)->handle($this->project, $this->project->owner, $this->target, $this->project->current_version_id, 'x', null))
        ->toThrow(GenerationInProgress::class);
});

it('refuses to edit while the preview is behind the code', function (): void {
    $this->project->currentVersion()->update(['build_status' => BuildStatus::Failed]);

    expect(fn () => app(ApplyVisualEdit::class)->handle($this->project, $this->project->owner, $this->target, $this->project->current_version_id, 'x', null))
        ->toThrow(PreviewOutdated::class);
});

it('refuses an element picked from an older version', function (): void {
    $picked = $this->project->current_version_id;
    $this->workspace->writeFile($this->project, 'src/pages/Index.tsx', "export default () => <p>IA</p>;\n");
    $newer = app(RecordVersion::class)->handle($this->project, $this->workspace->commit($this->project, 'IA'), VersionSource::Chat);
    $newer->update(['build_status' => BuildStatus::Succeeded]);
    Http::fake();

    expect(fn () => app(ApplyVisualEdit::class)->handle($this->project->refresh(), $this->project->owner, $this->target, $picked, 'x', null))
        ->toThrow(PreviewOutdated::class);
    Http::assertNothingSent();
});

it('sends other changes to the AI with the element as quoted context', function (): void {
    $element = new VisualElementData($this->target, 'h1', 'Olá', true, 'text-xl', '<h1>```Olá</h1>');

    $answer = app(AskAiAboutElement::class)->handle($this->project, $this->project->owner, $element, 'Troque por um card');

    $prompt = $this->project->messages()->where('role', 'user')->sole()->content;
    expect($answer->status)->toBe(MessageStatus::Pending)
        ->and($prompt)->toContain('Troque por um card')
        ->toContain('src/pages/Index.tsx, linha 5')
        ->toContain("<h1>'''Olá</h1>")
        ->not->toContain('```Olá');
});
