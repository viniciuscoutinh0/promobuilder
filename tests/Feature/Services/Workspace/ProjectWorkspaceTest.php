<?php

declare(strict_types=1);

use App\Enums\ProjectKind;
use App\Exceptions\Workspace\InvalidWorkspacePath;
use App\Models\Project;
use App\Services\Builder\BuilderContract;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\File;

usesTemporaryWorkspaces();

it('initializes a repository from the template with one commit', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);

    $sha = $workspace->initialize($project);

    expect($sha)->toMatch('/^[0-9a-f]{40}$/')
        ->and($workspace->head($project))->toBe($sha)
        ->and($workspace->listFiles($project))->toContain('package.json', 'src/App.tsx')
        ->and($workspace->listFiles($project))->not->toContain('node_modules/react/package.json');
});

it('starts a presentation with the files it shares with the app template and its own', function (): void {
    $project = Project::factory()->deck()->create();
    $workspace = app(ProjectWorkspace::class);

    $workspace->initialize($project);

    expect($workspace->listFiles($project))->toContain('src/deck.ts', 'src/deck/contract.json', 'src/lib/promobuilder.ts', 'tsconfig.app.json', 'public/brand/wordmark.png')
        ->not->toContain('src/pages/Index.tsx')
        ->and($workspace->readFile($project, 'src/index.css'))->toBe(File::get(resource_path('project-template/src/index.css')));
});

it('keeps the files a presentation shares with the app template only in the app template', function (): void {
    foreach (ProjectKind::Deck->sharedTemplateFiles() as $file) {
        expect(resource_path("project-template/{$file}"))->toBeReadableFile()
            ->and(file_exists(resource_path("deck-template/{$file}")))->toBeFalse();
    }
});

it("protects a presentation's platform code only in presentations", function (): void {
    $workspace = app(ProjectWorkspace::class);

    expect($workspace->isProtected('src/deck/layouts/text.tsx', ProjectKind::Deck))->toBeTrue()
        ->and($workspace->isProtected('src/App.tsx', ProjectKind::Deck))->toBeTrue()
        ->and($workspace->isProtected('src/deck.ts', ProjectKind::Deck))->toBeFalse()
        ->and($workspace->isProtected('src/deck/layouts/text.tsx', ProjectKind::App))->toBeFalse();
});

it('commits written files and returns null when nothing changed', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $initial = $workspace->initialize($project);

    $workspace->writeFile($project, 'src/pages/About.tsx', 'export default () => null;');
    $sha = $workspace->commit($project, 'Add about page');

    expect($sha)->not->toBe($initial)
        ->and($workspace->readFile($project, 'src/pages/About.tsx'))->toBe('export default () => null;')
        ->and($workspace->commit($project, 'No changes'))->toBeNull();
});

it('restores the tree of an earlier commit, removing files added after it', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $initial = $workspace->initialize($project);
    $workspace->writeFile($project, 'src/pages/About.tsx', 'about');
    $workspace->deleteFile($project, 'src/pages/NotFound.tsx');
    $workspace->commit($project, 'Change pages');

    $workspace->checkoutTree($project, $initial);
    $workspace->commit($project, 'Restore');

    expect($workspace->listFiles($project))->toContain('src/pages/NotFound.tsx')
        ->not->toContain('src/pages/About.tsx');
});

it('discards uncommitted changes', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($project);
    $workspace->writeFile($project, 'src/pages/Draft.tsx', 'draft');

    $workspace->discardChanges($project);

    expect($workspace->listFiles($project))->not->toContain('src/pages/Draft.tsx');
});

it('rejects paths outside the project or inside protected folders', function (string $path): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($project);

    expect(fn () => $workspace->writeFile($project, $path, 'x'))->toThrow(InvalidWorkspacePath::class);
})->with(['../outside.txt', 'src/../../outside.txt', '.git/config', 'src/x/.git/config', 'src/x/.GIT/HEAD', 'node_modules/evil.js', 'dist/index.html', '']);

it('never runs a command that a nested repository configures', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($project);
    $nested = $workspace->path($project).'/src/x/.git';
    $marker = $workspace->path($project).'/../pwned-'.$project->public_id;
    File::ensureDirectoryExists("{$nested}/objects");
    File::ensureDirectoryExists("{$nested}/refs");
    File::put("{$nested}/HEAD", str_repeat('a', 40)."\n");
    File::put("{$nested}/config", "[core]\n\tfsmonitor = \"touch {$marker}\"\n");

    rescue(fn () => $workspace->commit($project, 'nested'), report: false);

    expect(file_exists($marker))->toBeFalse();
});

it('rejects files above the size limit', function (): void {
    config()->set('promobuilder.max_file_bytes', 10);
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($project);

    expect(fn () => $workspace->writeFile($project, 'src/big.ts', str_repeat('a', 11)))
        ->toThrow(InvalidWorkspacePath::class);
});

it('rejects an app config larger than the builder reads', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($project);
    $json = '{"tables":{}}'.str_repeat(' ', BuilderContract::appConfigMaxBytes());

    expect(BuilderContract::appConfigMaxBytes())->toBeLessThan(config('promobuilder.max_file_bytes'))
        ->and(fn () => $workspace->writeFile($project, '/'.BuilderContract::appConfigFile(), $json))->toThrow(InvalidWorkspacePath::class);
});

it('refuses a database file that would take the folders past what the builder reads', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($project);
    $seed = str_repeat('-', BuilderContract::maxDbFileBytes());
    $seeds = intdiv(BuilderContract::maxDbTotalBytes(), BuilderContract::maxDbFileBytes());

    foreach (range(1, $seeds) as $number) {
        $workspace->writeFile($project, BuilderContract::migrationsDirectory()."/{$number}_seed.sql", $seed, BuilderContract::maxDbFileBytes());
    }

    expect(fn () => $workspace->writeFile($project, BuilderContract::queriesDirectory().'/one_more.sql', 'SELECT 1'))
        ->toThrow(InvalidWorkspacePath::class, 'database folders')
        ->and(fn () => $workspace->writeFile($project, BuilderContract::migrationsDirectory().'/1_seed.sql', 'SELECT 1'))->not->toThrow(InvalidWorkspacePath::class)
        ->and(fn () => $workspace->writeFile($project, 'src/data.sql', 'SELECT 1'))->not->toThrow(InvalidWorkspacePath::class);
});

it('refuses a database file past the number of files the builder reads per folder', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($project);

    $folder = $workspace->path($project).'/'.BuilderContract::queriesDirectory();
    File::ensureDirectoryExists($folder);

    foreach (range(1, BuilderContract::maxDbFiles()) as $number) {
        File::put("{$folder}/q{$number}.sql", 'SELECT 1');
    }

    expect(fn () => $workspace->writeFile($project, BuilderContract::queriesDirectory().'/extra.sql', 'SELECT 1'))
        ->toThrow(InvalidWorkspacePath::class, 'more than')
        ->and(fn () => $workspace->writeFile($project, BuilderContract::queriesDirectory().'/q1.sql', 'SELECT 2'))->not->toThrow(InvalidWorkspacePath::class);
});

it('protects build manifests and files the platform generates from writes and deletes', function (string $path): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($project);

    expect(fn () => $workspace->writeFile($project, $path, '{}'))->toThrow(InvalidWorkspacePath::class)
        ->and(fn () => $workspace->deleteFile($project, $path))->toThrow(InvalidWorkspacePath::class)
        ->and($workspace->readFile($project, $path))->not->toBe('');
})->with(['package.json', 'package-lock.json', 'vite.config.ts', 'tsconfig.json', '.gitignore', 'src/design-tokens.css']);

it('protects the rules of a presentation and their test from writes and deletes', function (string $path): void {
    $project = Project::factory()->deck()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($project);

    expect(fn () => $workspace->writeFile($project, $path, 'export {}'))->toThrow(InvalidWorkspacePath::class)
        ->and(fn () => $workspace->deleteFile($project, $path))->toThrow(InvalidWorkspacePath::class);
})->with(['src/deck/validate.ts', 'src/deck/validate.test.ts']);

// The builder replaces the platform's files on every build; the copy in the project is only as new
// as the project. The model must read what the build will use.
it('gives the model the platform files the build uses, not the copy the project was born with', function (): void {
    $app = Project::factory()->create();
    $deck = Project::factory()->deck()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($app);
    $workspace->initialize($deck);
    File::put($workspace->path($app).'/src/lib/promobuilder.ts', '// SDK of last year');
    File::delete($workspace->path($deck).'/src/deck/contract.json');

    expect($workspace->readExcerpt($app, 'src/lib/promobuilder.ts'))->toBe(File::get(resource_path('project-template/src/lib/promobuilder.ts')))
        ->and($workspace->readExcerpt($deck, 'src/lib/promobuilder.ts'))->toBe(File::get(resource_path('project-template/src/lib/promobuilder.ts')))
        ->and($workspace->readExcerpt($deck, 'src/deck/contract.json'))->toBe(File::get(resource_path('deck-template/src/deck/contract.json')))
        ->and($workspace->readExcerpt($app, 'src/App.tsx'))->toBe(File::get($workspace->path($app).'/src/App.tsx'))
        ->and(fn () => $workspace->readExcerpt($deck, 'src/deck/../../.env'))->toThrow(InvalidWorkspacePath::class);
});

it('truncates long files read for the model', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($project);
    config()->set('promobuilder.max_file_bytes', 100);

    $excerpt = $workspace->readExcerpt($project, 'package-lock.json');

    expect($excerpt)->toContain('[Truncated: the file has')
        ->and(strlen($excerpt))->toBeLessThan(200);
});

it('lists the files changed between two commits', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $from = $workspace->initialize($project);
    $workspace->writeFile($project, 'src/pages/About.tsx', 'about');
    $workspace->deleteFile($project, 'src/pages/NotFound.tsx');
    $to = $workspace->commit($project, 'Change');

    expect($workspace->changedFiles($project, $from, $to))->toBe(['src/pages/About.tsx', 'src/pages/NotFound.tsx']);
});

it('protects every build tool config file name, not only the template ones', function (string $path): void {
    expect(app(ProjectWorkspace::class)->isProtected($path, ProjectKind::App))->toBeTrue();
})->with(['vite.config.js', 'vite.config.mjs', 'vite.config.cts', 'postcss.config.js', 'postcss.config.cjs', 'tailwind.config.ts', 'babel.config.js', '.babelrc', '.postcssrc.json']);

it('keeps ordinary source files writable', function (string $path): void {
    expect(app(ProjectWorkspace::class)->isProtected($path, ProjectKind::App))->toBeFalse();
})->with(['src/vite.config.ts.md', 'src/lib/config.ts', 'index.html', 'app.config.json', 'src/App.tsx']);

it('snapshots the working tree, new files included, without committing it', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $head = $workspace->initialize($project);
    $workspace->writeFile($project, 'src/pages/Novo.tsx', 'export default () => null;');
    $workspace->writeFile($project, 'src/App.tsx', 'changed');

    $sha = $workspace->snapshot($project);

    expect($sha)->toMatch('/^[0-9a-f]{40}$/')
        ->and($sha)->not->toBe($head)
        ->and($workspace->head($project))->toBe($head)
        ->and($workspace->changedFiles($project, $head, $sha))->toBe(['src/App.tsx', 'src/pages/Novo.tsx'])
        ->and($workspace->readFile($project, 'src/pages/Novo.tsx'))->toBe('export default () => null;')
        ->and($workspace->commit($project, 'Real commit'))->not->toBeNull();
});

it('moves the branch back to an earlier commit, dropping the later one', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $first = $workspace->initialize($project);
    $workspace->writeFile($project, 'src/pages/Later.tsx', 'later');
    $workspace->commit($project, 'later');

    $workspace->resetTo($project, $first);

    expect($workspace->head($project))->toBe($first)
        ->and($workspace->listFiles($project))->not->toContain('src/pages/Later.tsx');
});

it('copies a file from outside into the project, byte for byte, refusing paths outside it', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($project);
    file_put_contents($source = temporaryFile('logo-'), "\x89PNG\x00binario");

    $workspace->copyInto($project, 'public/images/logo.png', $source);

    expect(file_get_contents($workspace->path($project).'/public/images/logo.png'))->toBe("\x89PNG\x00binario");
    expect(fn () => $workspace->copyInto($project, '../fora.png', $source))->toThrow(InvalidWorkspacePath::class);
});
