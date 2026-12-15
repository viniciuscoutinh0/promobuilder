<?php

declare(strict_types=1);

use App\Livewire\Projects\Index;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Services\Files\ProjectThumbnails;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('local'));

it('serves the photo of the app to people who see the project', function (): void {
    $project = Project::factory()->create();
    Storage::disk('local')->put(app(ProjectThumbnails::class)->path($project), 'jpeg-bytes');
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    $response = $this->actingAs($viewer)->get(route('projects.thumbnail', $project))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and($response->headers->get('Cache-Control'))->toContain('private');
});

it('hides the photo from people outside the project and answers 404 without one', function (): void {
    $project = Project::factory()->create();

    $this->actingAs($project->owner)->get(route('projects.thumbnail', $project))->assertNotFound();

    Storage::disk('local')->put(app(ProjectThumbnails::class)->path($project), 'jpeg-bytes');
    $this->actingAs(User::factory()->create())->get(route('projects.thumbnail', $project))->assertForbidden();
});

it('shows the photo over the initial, which stays when there is no photo or it does not load', function (): void {
    $user = User::factory()->creator()->create();
    $photographed = Project::factory()->for($user, 'owner')->create(['name' => 'Vendas']);
    Project::factory()->for($user, 'owner')->create(['name' => 'Estoque']);
    Storage::disk('local')->put(app(ProjectThumbnails::class)->path($photographed), 'jpeg-bytes');

    Livewire::actingAs($user)->test(Index::class)
        ->assertSeeHtml(route('projects.thumbnail', $photographed).'?v=')
        ->assertSeeHtml('onerror="this.remove()"')
        ->assertSeeHtml('>E</span>')
        ->assertSeeHtml('>V</span>');
});
