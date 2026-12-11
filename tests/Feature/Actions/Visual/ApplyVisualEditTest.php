<?php

declare(strict_types=1);

use App\Actions\Versions\RecordVersion;
use App\Actions\Visual\ApplyVisualEdit;
use App\Data\Visual\VisualTargetData;
use App\Enums\BuildStatus;
use App\Enums\MessageStatus;
use App\Enums\ProjectKind;
use App\Enums\VersionSource;
use App\Exceptions\Chat\GenerationInProgress;
use App\Exceptions\Visual\PreviewOutdated;
use App\Jobs\BuildVersionJob;
use App\Models\Message;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    config()->set('services.builder.url', 'http://builder.test');
    Queue::fake([BuildVersionJob::class]);
    $this->project = projectFromTemplate();
    $this->project->currentVersion->update(['build_status' => BuildStatus::Succeeded]);
    $this->workspace = app(ProjectWorkspace::class);
    $this->target = VisualTargetData::fromSrc('src/pages/Index.tsx:5:6', ProjectKind::App);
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

it('refuses the edit when the file changed while the builder worked', function (): void {
    Http::fake(['builder.test/visual/apply' => function () {
        $this->workspace->writeFile($this->project, 'src/pages/Index.tsx', "export default () => <p>Outro</p>;\n");
        $this->workspace->commit($this->project, 'Outro');

        return Http::response(['ok' => true, 'source' => "export default () => <h1>Novo</h1>;\n"]);
    }]);

    expect(fn () => app(ApplyVisualEdit::class)->handle($this->project, $this->project->owner, $this->target, $this->project->current_version_id, 'Novo', null))
        ->toThrow(PreviewOutdated::class);
    expect($this->project->versions()->count())->toBe(1);
});

it('refuses to edit while the AI is changing the project', function (): void {
    Message::factory()->for($this->project)->create(['status' => MessageStatus::Running]);

    expect(fn () => app(ApplyVisualEdit::class)->handle($this->project, $this->project->owner, $this->target, $this->project->current_version_id, 'x', null))
        ->toThrow(GenerationInProgress::class);
});

it('refuses to edit while the preview is behind the code', function (): void {
    $this->project->currentVersion->update(['build_status' => BuildStatus::Failed]);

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

it('edits a text of a deck slide in src/deck.ts as a visual version', function (): void {
    $this->workspace->writeFile($this->project, 'src/deck.ts', "export default defineDeck({ title: \"A\", slides: [{ layout: \"cover\", title: \"Antes\" }] })\n");
    $this->workspace->commit($this->project, 'Deck');
    Http::fake(['builder.test/visual/apply' => Http::response(['ok' => true, 'source' => "export default defineDeck({ title: \"A\", slides: [{ layout: \"cover\", title: \"Depois\" }] })\n"])]);

    $version = app(ApplyVisualEdit::class)->handle($this->project, $this->project->owner, VisualTargetData::fromSrc('src/deck.ts#slides.0.title', ProjectKind::Deck), $this->project->current_version_id, 'Depois', null);

    expect($version->source)->toBe(VersionSource::Visual)
        ->and($this->workspace->readFile($this->project, 'src/deck.ts'))->toContain('"Depois"')
        ->and($this->project->owner->refresh()->nakanoTransactions()->count())->toBe(0);
    Http::assertSent(fn (Request $request): bool => $request['field'] === 'slides.0.title' && $request['text'] === 'Depois' && ! isset($request['line']));
});
