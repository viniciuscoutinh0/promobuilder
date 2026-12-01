<?php

declare(strict_types=1);

use App\Livewire\Projects\Show;
use App\Models\Message;
use App\Models\Project;
use Livewire\Livewire;

it('narrates a running answer with the thinking line and the dot loader', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->pending()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('onGenerationUpdated', ['message_id' => $answer->id, 'status' => 'running', 'content' => '', 'activity' => 'Lendo src/App.tsx'])
        ->assertSeeHtml('class="t-think')
        ->assertSeeHtml('data-text="Lendo src/App.tsx…"')
        ->assertSeeHtml('class="t-matrix');
});

it('streams the answer text into a block that animates only the new words', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->pending()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('x-data="streamText"');
});

it('lights the border beam on the composer only while the agent works', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('t-beam')
        ->assertDontSeeHtml('data-beam-active');

    Message::factory()->for($project)->assistant()->pending()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('data-beam-active');
});

it('enters only the messages that arrive after the page opened', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['content' => 'Oi']);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('x-data="{ ready: false }"')
        ->assertSeeHtml('x-init="if (ready) $el.classList.add(\'t-enter\')"');
});

it('slides between the steps of the questionnaire and draws the check of a chosen option', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create([
        'content' => 'Antes de começar, preciso de algumas respostas.',
        'questions' => [['id' => 'q1', 'title' => 'Quem usa o app?', 'type' => 'single', 'options' => [
            ['id' => 'q1o1', 'label' => 'Funcionários', 'description' => 'Só funcionários.', 'recommended' => true],
            ['id' => 'q1o2', 'label' => 'Toda a empresa', 'description' => 'Qualquer login.', 'recommended' => false],
        ]]],
    ]);

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('class="t-page-slide')
        ->assertSeeHtml('t-page')
        ->assertSeeHtml(':inert="step !== index"')
        ->assertSeeHtml('t-check')
        ->assertSeeHtml(':aria-checked="isChosen(option.id)"');
});
