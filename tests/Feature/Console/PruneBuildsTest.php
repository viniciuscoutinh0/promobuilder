<?php

declare(strict_types=1);

use App\Models\Deployment;
use App\Models\Project;
use App\Models\Version;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->buildsPath = sys_get_temp_dir().'/promobuilder-builds-'.uniqid('', true);
    config()->set('promobuilder.builds_path', $this->buildsPath);
});

afterEach(function (): void {
    File::deleteDirectory($this->buildsPath);
});

/**
 * @return list<string> Build folders left, as "{number}" (preview) and "live/{number}".
 */
function buildFolders(string $root, Project $project): array
{
    $base = "{$root}/{$project->public_id}";
    $folders = [...array_map('basename', File::directories($base)), ...array_map(fn (string $dir): string => 'live/'.basename($dir), File::directories("{$base}/live"))];
    $folders = array_values(array_diff($folders, ['live']));
    sort($folders);

    return $folders;
}

it('keeps the preview of the latest build and the published builds people may still publish', function (): void {
    $project = Project::factory()->create();
    foreach (range(1, Version::PUBLISHABLE_COUNT + 3) as $number) {
        Version::factory()->for($project)->create(['number' => $number]);
        File::ensureDirectoryExists("{$this->buildsPath}/{$project->public_id}/{$number}");
        File::ensureDirectoryExists("{$this->buildsPath}/{$project->public_id}/live/{$number}");
    }
    // Deployed long ago: a rollback may still need it.
    Deployment::factory()->create(['project_id' => $project->id, 'version_id' => $project->versions()->where('number', 1)->value('id')]);
    // Still building: its folders are being written.
    Version::factory()->for($project)->pendingBuild()->create(['number' => 60]);
    File::ensureDirectoryExists("{$this->buildsPath}/{$project->public_id}/60");
    File::ensureDirectoryExists("{$this->buildsPath}/{$project->public_id}/somewhere-else");

    $this->artisan('promobuilder:prune-builds')->assertSuccessful();

    $live = array_map(fn (int $number): string => "live/{$number}", [1, ...range(4, Version::PUBLISHABLE_COUNT + 3)]);
    $expected = ['53', '60', 'somewhere-else', ...$live];
    sort($expected);
    expect(buildFolders($this->buildsPath, $project))->toBe($expected);
});

it('leaves the folders of a project it does not know', function (): void {
    File::ensureDirectoryExists("{$this->buildsPath}/01unknownproject0000000000/3");

    $this->artisan('promobuilder:prune-builds')->assertSuccessful();

    expect(File::isDirectory("{$this->buildsPath}/01unknownproject0000000000/3"))->toBeTrue();
});

it('prunes the old builds of a deleted project too, and keeps its latest', function (): void {
    $project = Project::factory()->create();
    foreach ([1, 2] as $number) {
        Version::factory()->for($project)->create(['number' => $number]);
        File::ensureDirectoryExists("{$this->buildsPath}/{$project->public_id}/{$number}");
    }
    File::ensureDirectoryExists("{$this->buildsPath}/{$project->public_id}/live/2");
    $project->delete();

    $this->artisan('promobuilder:prune-builds')->assertSuccessful();

    expect(buildFolders($this->buildsPath, $project))->toBe(['2', 'live/2']);
});
