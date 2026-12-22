<?php

declare(strict_types=1);

use App\Livewire\Emails\SendLog;
use App\Models\EmailSend;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Livewire\Livewire;

function loggedSend(Project $project, string $email, string $state = 'sent'): EmailSend
{
    return EmailSend::factory()->for($project)->{$state}()->create(['recipients' => ['to' => [$email], 'cc' => [], 'bcc' => []]]);
}

it('lists the emails of one project, by status', function (): void {
    $project = Project::factory()->create();
    loggedSend($project, 'ana@promofarma.com.br');
    loggedSend($project, 'joao@promofarma.com.br', 'failed');
    loggedSend(Project::factory()->create(), 'outro@promofarma.com.br');

    Livewire::actingAs($project->owner)->test(SendLog::class, ['project' => $project])
        ->assertSee('ana@promofarma.com.br')
        ->assertSee('joao@promofarma.com.br')
        ->assertDontSee('outro@promofarma.com.br')
        ->set('status', 'failed')
        ->assertSee('joao@promofarma.com.br')
        ->assertDontSee('ana@promofarma.com.br');
});

it('lists the emails of every app for the admins, by project and by status', function (): void {
    $trocas = Project::factory()->create(['name' => 'Trocas']);
    loggedSend($trocas, 'ana@promofarma.com.br');
    loggedSend(Project::factory()->create(['name' => 'Vendas']), 'joao@promofarma.com.br', 'failed');

    Livewire::actingAs(User::factory()->admin()->create())->test(SendLog::class)
        ->assertSee('Trocas')
        ->assertSee('joao@promofarma.com.br')
        ->set('projectFilter', (string) $trocas->id)
        ->assertSee('ana@promofarma.com.br')
        ->assertDontSee('joao@promofarma.com.br')
        ->set('projectFilter', '')
        ->set('status', 'failed')
        ->assertSee('joao@promofarma.com.br')
        ->assertDontSee('ana@promofarma.com.br');
});

it('shows a project log only to its people and every project log only to admins', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs(ProjectMember::factory()->create()->user)->test(SendLog::class, ['project' => $project])->assertForbidden();
    Livewire::actingAs($project->owner)->test(SendLog::class)->assertForbidden();
});

it('keeps the emails of a deleted project in the admins log and in its filter', function (): void {
    $project = Project::factory()->create(['name' => 'Trocas']);
    loggedSend($project, 'ana@promofarma.com.br');
    $project->delete();

    $log = Livewire::actingAs(User::factory()->admin()->create())->test(SendLog::class);

    expect($log->instance()->sendingProjects->pluck('name')->all())->toBe(['Trocas'])
        ->and($log->instance()->sends->sole()->project->name)->toBe('Trocas');
});
