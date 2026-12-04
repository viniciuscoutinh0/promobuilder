<?php

declare(strict_types=1);

use App\Livewire\Projects\Files;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\ProjectMember;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('local'));

it('lists the project files with their download links', function (): void {
    $project = Project::factory()->create();
    $file = ProjectFile::factory()->for($project)->create(['name' => 'Metas.xlsx']);

    Livewire::actingAs($project->owner)->test(Files::class, ['project' => $project])
        ->assertSee('Metas.xlsx')
        ->assertSeeHtml(route('projects.files.download', [$project, $file]));
});

it('keeps the files an editor uploads', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Files::class, ['project' => $project])
        ->set('uploads', [UploadedFile::fake()->create('briefing.docx', 20, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')])
        ->assertHasNoErrors()
        ->assertSee('briefing.docx')
        ->assertDispatched('project-files::changed');

    expect($project->files()->sole()->name)->toBe('briefing.docx');
});

it('refuses a type the platform does not read', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Files::class, ['project' => $project])
        ->set('uploads', [UploadedFile::fake()->create('antigo.doc', 20, 'application/msword')])
        ->assertHasErrors('uploads.0');

    expect($project->files()->count())->toBe(0);
});

it('lets viewers see and download, but not upload or delete', function (): void {
    $project = Project::factory()->create();
    $file = ProjectFile::factory()->for($project)->create(['name' => 'Metas.xlsx']);
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Files::class, ['project' => $project])
        ->assertSee('Metas.xlsx')
        ->assertDontSee('Solte arquivos aqui')
        ->set('uploads', [UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')])
        ->call('delete', $file->id);

    expect($project->files()->count())->toBe(1);
});

it('stops answering users removed from the project', function (): void {
    $project = Project::factory()->create();
    $member = ProjectMember::factory()->for($project)->create();
    $component = Livewire::actingAs($member->user)->test(Files::class, ['project' => $project]);
    $member->delete();

    $component->call('refreshFiles')->assertForbidden();
});

it('deletes a file for editors', function (): void {
    $project = Project::factory()->create();
    $file = ProjectFile::factory()->for($project)->create();

    Livewire::actingAs($project->owner)->test(Files::class, ['project' => $project])
        ->call('delete', $file->id)
        ->assertDispatched('project-files::changed');

    expect($project->files()->count())->toBe(0);
});

it('tells the person to save old Office files in the new format', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Files::class, ['project' => $project])
        ->set('uploads', [UploadedFile::fake()->create('apresentacao.ppt', 20, 'application/vnd.ms-powerpoint')])
        ->assertHasErrors('uploads.0')
        ->assertSee('salve como .pptx');
});
