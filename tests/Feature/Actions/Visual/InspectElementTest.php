<?php

declare(strict_types=1);

use App\Actions\Visual\InspectElement;
use App\Data\Visual\VisualTargetData;
use App\Enums\BuildStatus;
use App\Enums\ProjectKind;
use App\Exceptions\Visual\PreviewOutdated;
use App\Jobs\BuildVersionJob;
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
    $this->target = VisualTargetData::fromSrc('src/pages/Index.tsx:5:6', ProjectKind::App);
});

it('describes the element from the current source of the file', function (): void {
    Http::fake(['builder.test/visual/inspect' => Http::response(['ok' => true, 'element' => [
        'tag' => 'h1', 'text' => 'Olá', 'classEditable' => true, 'className' => 'text-xl', 'snippet' => '<h1>Olá</h1>',
    ]])]);

    $element = app(InspectElement::class)->handle($this->project, $this->target, 1);

    expect($element->tag)->toBe('h1')->and($element->versionId)->toBe($this->project->current_version_id);
    Http::assertSent(fn (Request $request): bool => $request['source'] === app(ProjectWorkspace::class)->readFile($this->project, 'src/pages/Index.tsx'));
});

it('refuses to inspect while the preview is behind the code', function (): void {
    $this->project->currentVersion->update(['build_status' => BuildStatus::Pending]);

    expect(fn () => app(InspectElement::class)->handle($this->project, $this->target, 1))->toThrow(PreviewOutdated::class);
});

it('refuses an element picked in a preview of another version', function (): void {
    Http::fake();

    expect(fn () => app(InspectElement::class)->handle($this->project, $this->target, 7))->toThrow(PreviewOutdated::class);
    Http::assertNothingSent();
});
