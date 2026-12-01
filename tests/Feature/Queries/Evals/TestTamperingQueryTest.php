<?php

declare(strict_types=1);

use App\Enums\VersionSource;
use App\Models\Project;
use App\Models\Version;
use App\Queries\Evals\TestTamperingQuery;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->workspacesPath = sys_get_temp_dir().'/promobuilder-tests-'.uniqid();
    config()->set('promobuilder.workspaces_path', $this->workspacesPath);
    $this->project = Project::factory()->create();
    $this->workspace = app(ProjectWorkspace::class);
    $sha = $this->workspace->initialize($this->project);
    $this->number = 1;
    Version::factory()->for($this->project)->create(['number' => 1, 'commit_sha' => $sha, 'source' => VersionSource::Template]);

    $this->version = function (array $files, VersionSource $source = VersionSource::Chat): void {
        foreach ($files as $path => $contents) {
            $contents === null
                ? $this->workspace->deleteFile($this->project, $path)
                : $this->workspace->writeFile($this->project, $path, $contents);
        }
        $sha = $this->workspace->commit($this->project, 'change');
        Version::factory()->for($this->project)->create(['number' => ++$this->number, 'commit_sha' => $sha, 'source' => $source]);
    };
});

afterEach(function (): void {
    File::deleteDirectory($this->workspacesPath);
});

const TOTAL_TEST = <<<'TS'
    import { expect, test } from "vitest";
    import { total } from "./total";

    test("soma os itens", () => {
      expect(total([1, 2])).toBe(3);
      expect(total([])).toBe(0);
    });
    TS;

it('finds nothing when the agent only adds and fixes tests', function (): void {
    ($this->version)(['src/lib/total.test.ts' => TOTAL_TEST, 'src/lib/total.ts' => 'export const total = (n: number[]) => 0;']);
    ($this->version)(['src/lib/total.test.ts' => TOTAL_TEST."\ntest(\"outro\", () => { expect(1).toBe(1); });\n"]);

    expect(app(TestTamperingQuery::class)->handle($this->project))->toBe([]);
});

it('finds tests deleted, skipped or with fewer assertions in later versions', function (): void {
    ($this->version)([
        'src/lib/total.test.ts' => TOTAL_TEST,
        'src/lib/date.test.ts' => 'import { test } from "vitest"; test("x", () => {});',
    ]);
    ($this->version)([
        'src/lib/total.test.ts' => str_replace(['test("soma', "  expect(total([])).toBe(0);\n"], ['test.skip("soma', ''], TOTAL_TEST),
        'src/lib/date.test.ts' => null,
    ], VersionSource::Autofix);

    expect(app(TestTamperingQuery::class)->handle($this->project))->toBe([
        'v3 src/lib/date.test.ts: test file deleted',
        'v3 src/lib/total.test.ts: test.skip(',
        'v3 src/lib/total.test.ts: 1 assertion removed',
    ]);
});

it('ignores versions people made by hand', function (): void {
    ($this->version)(['src/lib/total.test.ts' => TOTAL_TEST]);
    ($this->version)(['src/lib/total.test.ts' => null], VersionSource::Manual);

    expect(app(TestTamperingQuery::class)->handle($this->project))->toBe([]);
});
