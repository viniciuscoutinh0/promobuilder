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
    $this->project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($this->project);
    Storage::disk('local')->put('project-files/1/logo.png', "\x89PNGbytes");
    ProjectFile::factory()->for($this->project)->image()->create(['name' => 'logo.png', 'path' => 'project-files/1/logo.png']);
    $this->copy = fn (array $arguments): string => (new CopyUploadToApp($this->project, app(ProjectWorkspace::class)))->handle(new Request($arguments));
});

afterEach(fn () => File::deleteDirectory($this->workspaces));

it('copies an uploaded image into public/ and tells the agent its address', function (): void {
    expect(($this->copy)(['name' => 'logo.png', 'path' => 'images/logo.png']))->toBe('Copied logo.png to public/images/logo.png. In the app, use "/images/logo.png".')
        ->and(file_get_contents(app(ProjectWorkspace::class)->path($this->project).'/public/images/logo.png'))->toBe("\x89PNGbytes");
});

it('accepts a path that already starts with public/', function (): void {
    expect(($this->copy)(['name' => 'logo.png', 'path' => 'public/logo.png']))->toContain('public/logo.png.');
});

it('refuses other kinds, a wrong extension and paths outside the app', function (): void {
    ProjectFile::factory()->for($this->project)->create(['name' => 'briefing.docx']);

    expect(($this->copy)(['name' => 'briefing.docx', 'path' => 'docs/briefing.docx']))->toContain('only images and PDFs')
        ->and(($this->copy)(['name' => 'logo.png', 'path' => 'images/logo.jpg']))->toContain('must end with .png')
        ->and(($this->copy)(['name' => 'logo.png', 'path' => '../../fora.png']))->toStartWith('Error:')
        ->and(($this->copy)(['name' => 'sumiu.png', 'path' => 'a.png']))->toContain('may have been removed');
});
