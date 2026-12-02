<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

function storedBriefing(Project $project): ProjectFile
{
    $file = ProjectFile::factory()->for($project)->create(['name' => 'Briefing da loja.docx', 'path' => 'project-files/1/b.docx']);
    Storage::disk('local')->put($file->path, 'conteúdo');

    return $file;
}

it('lets people who see the project download the original with its name', function (): void {
    $project = Project::factory()->create();
    $file = storedBriefing($project);
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    $this->actingAs($viewer)->get(route('projects.files.download', [$project, $file]))
        ->assertOk()
        ->assertDownload('Briefing da loja.docx');
});

it('denies people outside the project', function (): void {
    $project = Project::factory()->create();
    $file = storedBriefing($project);

    $this->actingAs(User::factory()->create())->get(route('projects.files.download', [$project, $file]))
        ->assertForbidden();
});

it('does not serve a file of another project through this one', function (): void {
    $file = storedBriefing(Project::factory()->create());
    $other = Project::factory()->create();

    $this->actingAs($other->owner)->get(route('projects.files.download', [$other, $file]))
        ->assertNotFound();
});
