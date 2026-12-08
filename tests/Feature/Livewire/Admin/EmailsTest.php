<?php

declare(strict_types=1);

use App\Enums\MailDriver;
use App\Livewire\Admin\Emails;
use App\Models\EmailSend;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\Project;
use App\Models\User;
use Livewire\Livewire;

it('creates and edits a provider without showing the secret back', function (): void {
    $component = Livewire::actingAs(User::factory()->admin()->create())->test(Emails::class)
        ->call('createProvider')
        ->set('providerForm.name', 'Resend')
        ->set('providerForm.driver', MailDriver::Resend->value)
        ->set('providerForm.from_address', 'apps@promofarma.com.br')
        ->set('providerForm.secret', 're_secret_wxyz')
        ->call('saveProvider')
        ->assertHasNoErrors()
        ->assertSee('Resend')
        ->assertSee('Sem teste')
        ->assertDontSee('re_secret');

    $provider = MailProvider::query()->sole();

    $component->call('editProvider', $provider->id)
        ->assertSet('providerForm.secret', '')
        ->set('providerForm.name', 'Resend principal')
        ->call('saveProvider')
        ->assertHasNoErrors();

    expect($provider->refresh())->name->toBe('Resend principal')->secret->toBe('re_secret_wxyz');
});

it('asks for what each driver needs', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Emails::class)
        ->call('createProvider')
        ->set('providerForm.name', 'SES')
        ->set('providerForm.driver', MailDriver::Ses->value)
        ->set('providerForm.from_address', 'apps@promofarma.com.br')
        ->call('saveProvider')
        ->assertHasErrors(['providerForm.access_key_id', 'providerForm.region', 'providerForm.secret'])
        ->set('providerForm.driver', MailDriver::Smtp->value)
        ->set('providerForm.host', '')
        ->call('saveProvider')
        ->assertHasErrors(['providerForm.host'])
        ->assertHasNoErrors(['providerForm.secret']);
});

it('tests a provider, then puts it in use', function (): void {
    $sent = fakeProviderMailer();
    $provider = MailProvider::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Emails::class)
        ->call('useProvider', $provider->id)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => str_contains($params['slots']['text'], 'Envie um teste'))
        ->call('testProvider', $provider->id)
        ->assertSee('Passou')
        ->call('useProvider', $provider->id)
        ->assertSee('Em uso');

    expect($sent->messages())->toHaveCount(1)
        ->and(MailSettings::current()->mail_provider_id)->toBe($provider->id);
});

it('says when the test fails', function (): void {
    fakeProviderMailer(new RuntimeException('Connection refused'));
    $provider = MailProvider::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Emails::class)
        ->call('testProvider', $provider->id)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['dataset']['variant'] === 'danger');

    expect($provider->refresh()->tested_at)->toBeNull();
});

it('refuses to delete the provider in use', function (): void {
    $provider = MailProvider::factory()->tested()->create();
    MailSettings::current()->update(['mail_provider_id' => $provider->id]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Emails::class)
        ->call('deleteProvider', $provider->id)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['dataset']['variant'] === 'warning');

    expect(MailProvider::query()->count())->toBe(1);
});

it('saves the extra domains and the limits, refusing what is not a domain', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Emails::class)
        ->set('settingsForm.extra_domains', 'fornecedor.com.br, @errado')
        ->call('saveSettings')
        ->assertHasErrors(['settingsForm.extra_domains'])
        ->set('settingsForm.extra_domains', "Fornecedor.com.br\nparceiro.com")
        ->set('settingsForm.daily_limit', '200')
        ->call('saveSettings')
        ->assertHasNoErrors()
        ->assertSet('settingsForm.extra_domains', 'fornecedor.com.br, parceiro.com');

    expect(MailSettings::current())->extra_domains->toBe(['fornecedor.com.br', 'parceiro.com'])->daily_limit->toBe(200);
});

it('is only for admins', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.emails'))->assertForbidden();
    Livewire::actingAs(User::factory()->create())->test(Emails::class)->assertForbidden();
});

it('lists the emails of every app, by project and by status', function (): void {
    $trocas = Project::factory()->create(['name' => 'Trocas']);
    $vendas = Project::factory()->create(['name' => 'Vendas']);
    EmailSend::factory()->for($trocas)->sent()->create(['recipients' => ['to' => ['ana@promofarma.com.br'], 'cc' => [], 'bcc' => []]]);
    EmailSend::factory()->for($vendas)->failed()->create(['recipients' => ['to' => ['joao@promofarma.com.br'], 'cc' => [], 'bcc' => []]]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Emails::class)
        ->assertSee('ana@promofarma.com.br')
        ->assertSee('joao@promofarma.com.br')
        ->set('project', (string) $trocas->id)
        ->assertSee('ana@promofarma.com.br')
        ->assertDontSee('joao@promofarma.com.br')
        ->set('project', '')
        ->set('status', 'failed')
        ->assertSee('joao@promofarma.com.br')
        ->assertDontSee('ana@promofarma.com.br');
});
