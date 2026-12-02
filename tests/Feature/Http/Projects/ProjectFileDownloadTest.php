<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    $this->project = Project::factory()->create();
    $this->file = ProjectFile::factory()->for($this->project)->create(['name' => 'Briefing da loja.docx', 'path' => 'project-files/1/b.docx']);
    Storage::disk('local')->put($this->file->path, 'conteúdo');
});

it('lets people who see the project download the original with its name', function (): void {
    $viewer = ProjectMember::factory()->viewer()->for($this->project)->create()->user;

    $this->actingAs($viewer)->get(route('projects.files.download', [$this->project, $this->file]))
        ->assertOk()
        ->assertDownload('Briefing da loja.docx');
});

it('denies people outside the project', function (): void {
    $this->actingAs(User::factory()->create())->get(route('projects.files.download', [$this->project, $this->file]))
        ->assertForbidden();
});

it('does not serve a file of another project through this one', function (): void {
    $other = Project::factory()->create();

    $this->actingAs($other->owner)->get(route('projects.files.download', [$other, $this->file]))
        ->assertNotFound();
});
