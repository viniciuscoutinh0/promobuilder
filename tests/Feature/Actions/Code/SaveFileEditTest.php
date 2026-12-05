<?php

declare(strict_types=1);

use App\Actions\Code\SaveFileEdit;
use App\Enums\VersionSource;
use App\Exceptions\Workspace\InvalidWorkspacePath;
use App\Jobs\BuildVersionJob;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\Queue;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    Queue::fake([BuildVersionJob::class]);
    $this->project = projectFromTemplate();
    $this->workspace = app(ProjectWorkspace::class);
});

it('commits a manual edit as a new version', function (): void {
    $version = app(SaveFileEdit::class)->handle($this->project, $this->project->owner, 'src/pages/Index.tsx', 'export default () => null;');

    expect($version->source)->toBe(VersionSource::Manual)
        ->and($version->number)->toBe(2)
        ->and($version->summary)->toBe('Editou src/pages/Index.tsx')
        ->and($this->workspace->readFile($this->project, 'src/pages/Index.tsx'))->toBe('export default () => null;');
});

it('refuses protected files', function (): void {
    expect(fn () => app(SaveFileEdit::class)->handle($this->project, $this->project->owner, 'package.json', '{}'))
        ->toThrow(InvalidWorkspacePath::class);
});
