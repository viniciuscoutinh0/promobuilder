<?php

declare(strict_types=1);

use App\Enums\BuildStatus;
use App\Livewire\Projects\Canvas;
use App\Models\Project;
use App\Models\Version;
use Livewire\Livewire;

it('holds a skeleton over the preview until the project has its first build', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->pendingBuild()->create();
    $project->update(['current_version_id' => $version->id]);

    Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->assertSeeHtml('t-skel-skeleton')
        ->assertSeeHtml('class="t-skel h-full"')
        ->assertSeeHtml('built: false');
});

it('keeps the built preview visible with a shimmer bar while a new build runs', function (): void {
    $project = Project::factory()->create();
    Version::factory()->for($project)->create();
    $building = Version::factory()->for($project)->pendingBuild()->create();
    $project->update(['current_version_id' => $building->id]);

    Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->assertSeeHtml('class="t-skel h-full is-revealed"')
        ->assertSeeHtml('built: true')
        ->assertSeeHtml('t-build-bar');

    $building->update(['build_status' => BuildStatus::Succeeded]);

    Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->assertDontSeeHtml('t-build-bar');
});

it('puts the canvas views, the page address and publishing in the canvas toolbar', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->assertSeeHtml('aria-label="Preview"')
        ->assertSeeHtml('aria-label="Código"')
        ->assertSeeHtml('aria-label="Endereço da página"')
        ->assertSeeHtml('aria-label="Abrir em nova aba"')
        ->assertSeeHtml('data-canvas-panel');
});
