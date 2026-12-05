<?php

declare(strict_types=1);

use App\Livewire\Projects\Show;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use Livewire\Livewire;

it('denies people outside the project', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('projects.show', Project::factory()->create()))
        ->assertForbidden();
});

it('shows the conversation and a preview frame on the preview host', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['content' => 'Crie um painel']);
    Message::factory()->for($project)->assistant()->create(['content' => 'Painel criado.']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSee('Crie um painel')
        ->assertSee('Painel criado.')
        ->assertSeeHtml($project->public_id.'.preview.test/__pb/auth?code=');
});
