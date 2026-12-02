<?php

declare(strict_types=1);

use App\Ai\Tools\CopyUploadToApp;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Tools\Request;

beforeEach(function (): void {
    config()->set('promobuilder.workspaces_path', $this->workspaces = sys_get_temp_dir().'/promobuilder-tests-'.uniqid());
    Storage::fake('local');
});

afterEach(fn () => File::deleteDirectory($this->workspaces));

function projectWithLogo(): Project
{
    $project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($project);
    Storage::disk('local')->put('project-files/1/logo.png', "\x89PNGbytes");
    ProjectFile::factory()->for($project)->image()->create(['name' => 'logo.png', 'path' => 'project-files/1/logo.png']);

    return $project;
}

function copyUpload(Project $project, array $arguments): string
{
    return (new CopyUploadToApp($project, app(ProjectWorkspace::class)))->handle(new Request($arguments));
}

it('copies an uploaded image into public/ and tells the agent its address', function (): void {
    $project = projectWithLogo();

    expect(copyUpload($project, ['name' => 'logo.png', 'path' => 'images/logo.png']))->toBe('Copied logo.png to public/images/logo.png. In the app, use "/images/logo.png".')
        ->and(file_get_contents(app(ProjectWorkspace::class)->path($project).'/public/images/logo.png'))->toBe("\x89PNGbytes");
});

it('accepts a path that already starts with public/', function (): void {
    expect(copyUpload(projectWithLogo(), ['name' => 'logo.png', 'path' => 'public/logo.png']))->toContain('public/logo.png.');
});

it('refuses other kinds, a wrong extension, paths outside the app and removed files', function (): void {
    $project = projectWithLogo();
    ProjectFile::factory()->for($project)->create(['name' => 'briefing.docx']);

    expect(copyUpload($project, ['name' => 'briefing.docx', 'path' => 'docs/briefing.docx']))->toContain('only images and PDFs')
        ->and(copyUpload($project, ['name' => 'logo.png', 'path' => 'images/logo.jpg']))->toContain('must end with .png')
        ->and(copyUpload($project, ['name' => 'logo.png', 'path' => '../../fora.png']))->toStartWith('Error:')
        ->and(copyUpload($project, ['name' => 'sumiu.png', 'path' => 'a.png']))->toContain('it was removed, or never uploaded');
});

it('never copies an SVG, which could run scripts on the app domain', function (): void {
    $project = projectWithLogo();
    ProjectFile::factory()->for($project)->image()->create(['name' => 'icone.svg', 'extension' => 'svg']);

    expect(copyUpload($project, ['name' => 'icone.svg', 'path' => 'icone.svg']))->toContain('can carry scripts');
});

it('waits for a file still being read', function (): void {
    $project = projectWithLogo();
    ProjectFile::factory()->for($project)->image()->processing()->create(['name' => 'novo.png']);

    expect(copyUpload($project, ['name' => 'novo.png', 'path' => 'novo.png']))->toContain('not ready yet');
});
