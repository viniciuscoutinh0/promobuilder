<?php

declare(strict_types=1);

use App\Enums\ProjectSection;
use App\Livewire\Projects\Canvas;
use App\Livewire\Projects\Emails;
use App\Models\EmailSend;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Version;
use Livewire\Livewire;

function useMailProvider(): void
{
    MailSettings::current()->update(['mail_provider_id' => MailProvider::factory()->tested()->create()->id]);
}

it('lets the owner turn the emails on and off', function (): void {
    useMailProvider();
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Emails::class, ['project' => $project])
        ->assertSee('Envie e-mails do seu app')
        ->call('enable')
        ->assertSee('Ligado')
        ->assertSee('Desativar');

    expect($project->refresh()->emailsEnabled())->toBeTrue();

    Livewire::actingAs($project->owner)->test(Emails::class, ['project' => $project])
        ->call('disable')
        ->assertSee('Envie e-mails do seu app');

    expect($project->refresh()->emailsEnabled())->toBeFalse();
});

it('shows the section read-only to editors and viewers', function (): void {
    useMailProvider();
    $project = Project::factory()->create(['emails_enabled_at' => now()]);
    $editor = ProjectMember::factory()->for($project)->create()->user;

    Livewire::actingAs($editor)->test(Emails::class, ['project' => $project])
        ->assertSee('Ligado')
        ->assertDontSee('Desativar')
        ->call('disable')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === Emails::ONLY_OWNER);

    expect($project->refresh()->emailsEnabled())->toBeTrue();
});

it('keeps Ativar off and says so while the admins have not configured a provider', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Emails::class, ['project' => $project])
        ->assertSee('E-mail não configurado pela administração')
        ->call('enable')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['dataset']['variant'] === 'warning');

    expect($project->refresh()->emailsEnabled())->toBeFalse();
});

it('shows the allowed domains and limits in the details', function (): void {
    config()->set('promobuilder.invite_domains', ['promofarma.com.br']);
    MailSettings::current()->update(['extra_domains' => ['fornecedor.com.br'], 'daily_limit' => 300]);
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Emails::class, ['project' => $project])
        ->assertSee('promofarma.com.br, fornecedor.com.br')
        ->assertSee('Até 300 e-mails por dia');
});

it('is a section of Mais and hidden from people outside the project', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->assertSeeHtml('data-section="'.ProjectSection::Emails->value.'"');
    Livewire::actingAs(ProjectMember::factory()->create()->user)->test(Emails::class, ['project' => $project])->assertForbidden();
});

it('shows the templates of the newest build and the emails the app sent, by status', function (): void {
    useMailProvider();
    $project = Project::factory()->create(['emails_enabled_at' => now()]);
    Version::factory()->for($project)->create(['email_templates' => [
        'troca-aprovada' => ['subject' => 'Troca {{numero}} aprovada', 'variables' => ['numero' => 'number'], 'html' => '<p>{{numero}}</p>'],
    ]]);
    EmailSend::factory()->for($project)->sent()->create(['recipients' => ['to' => ['ana@promofarma.com.br'], 'cc' => [], 'bcc' => []]]);
    EmailSend::factory()->for($project)->failed()->preview()->create(['recipients' => ['to' => ['joao@promofarma.com.br'], 'cc' => [], 'bcc' => []]]);
    EmailSend::factory()->create(['recipients' => ['to' => ['outro@promofarma.com.br'], 'cc' => [], 'bcc' => []]]);

    Livewire::actingAs($project->owner)->test(Emails::class, ['project' => $project])
        ->assertSee('troca-aprovada')
        ->assertSee('Troca {{numero}} aprovada')
        ->assertSeeInOrder(['Enviados hoje', '2'])
        ->assertSee('ana@promofarma.com.br')
        ->assertSee('joao@promofarma.com.br')
        ->assertDontSee('outro@promofarma.com.br')
        ->set('status', 'failed')
        ->assertSee('joao@promofarma.com.br')
        ->assertDontSee('ana@promofarma.com.br');
});
