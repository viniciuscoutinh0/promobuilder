<?php

declare(strict_types=1);

use App\Enums\ProjectRole;
use App\Mail\ProjectShared;
use App\Models\Project;
use App\Models\User;

it('tells who shared which project, with what role, and links to it', function (): void {
    $project = Project::factory()->create(['name' => 'Controle de estoque']);
    $mail = new ProjectShared($project, ProjectRole::Editor, User::factory()->create(['name' => 'Ana Souza']));

    $mail->assertHasSubject('Ana Souza compartilhou "Controle de estoque" com você')
        ->assertSeeInHtml('Ana Souza compartilhou o projeto')
        ->assertSeeInHtml('Controle de estoque')
        ->assertSeeInHtml('Editor')
        ->assertSeeInHtml(ProjectRole::Editor->description())
        ->assertSeeInHtml(route('projects.show', $project))
        ->assertSeeInHtml('Abrir o projeto');
});

it('invites someone who has never signed in to sign in with their company account', function (): void {
    $project = Project::factory()->create(['name' => 'Controle de estoque']);
    $mail = new ProjectShared($project, ProjectRole::Viewer, User::factory()->create(['name' => 'Ana Souza']), invitation: true);

    $mail->assertHasSubject('Ana Souza convidou você para "Controle de estoque"')
        ->assertSeeInHtml('Ana Souza convidou você para o projeto')
        ->assertSeeInHtml('conta da empresa')
        ->assertSeeInHtml('Visualizador');
});

it('shows a name written as markdown as plain text, never as a link', function (): void {
    $project = Project::factory()->create(['name' => '[Clique aqui](https://evil.example) **urgente**']);
    $mail = new ProjectShared($project, ProjectRole::Editor, User::factory()->create(['name' => '![x](https://evil.example/a.png)']));

    $mail->assertDontSeeInHtml('href="https://evil.example"', false)
        ->assertDontSeeInHtml('src="https://evil.example/a.png"', false)
        ->assertDontSeeInHtml('<strong>urgente</strong>', false)
        ->assertSeeInText('[Clique aqui](https://evil.example) **urgente**');
});
