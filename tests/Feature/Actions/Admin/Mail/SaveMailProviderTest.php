<?php

declare(strict_types=1);

use App\Actions\Admin\Mail\SaveMailProvider;
use App\Data\Mail\MailProviderData;
use App\Enums\MailDriver;
use App\Exceptions\Mail\MailProviderFailed;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function mailProviderData(array $overrides = []): MailProviderData
{
    return new MailProviderData(...[
        'name' => 'SMTP da casa',
        'driver' => MailDriver::Smtp,
        'fromAddress' => 'apps@promofarma.com.br',
        'host' => 'smtp.promofarma.int',
        'port' => 587,
        'username' => 'apps',
        'secret' => 'senha-forte-123',
        ...$overrides,
    ]);
}

it('stores the provider with the secret encrypted and records who saved it', function (): void {
    $admin = User::factory()->admin()->create();

    $provider = app(SaveMailProvider::class)->handle(null, mailProviderData(), $admin);

    expect($provider->refresh())
        ->secret->toBe('senha-forte-123')
        ->host->toBe('smtp.promofarma.int')
        ->tested_at->toBeNull()
        ->updated_by->toBe($admin->id)
        ->and(DB::table('mail_providers')->value('secret'))->not->toContain('senha-forte')
        ->and($provider->toArray())->not->toHaveKey('secret');
});

it('keeps the stored secret when the edit leaves it blank and drops fields of another driver', function (): void {
    $provider = MailProvider::factory()->create(['secret' => 'old']);

    app(SaveMailProvider::class)->handle($provider, mailProviderData([
        'driver' => MailDriver::Ses, 'secret' => null, 'accessKeyId' => 'AKIA1', 'region' => 'sa-east-1',
    ]), User::factory()->admin()->create());

    expect($provider->refresh())
        ->secret->toBe('old')
        ->host->toBeNull()
        ->port->toBeNull()
        ->access_key_id->toBe('AKIA1')
        ->region->toBe('sa-east-1');
});

it('asks for a new test when the connection changes, not when only the name does', function (): void {
    $provider = MailProvider::factory()->tested()->create();
    $admin = User::factory()->admin()->create();

    app(SaveMailProvider::class)->handle($provider, mailProviderData(['host' => $provider->host, 'secret' => null, 'fromAddress' => $provider->from_address, 'username' => $provider->username, 'port' => $provider->port]), $admin);
    expect($provider->refresh()->tested_at)->not->toBeNull();

    app(SaveMailProvider::class)->handle($provider, mailProviderData(['host' => 'outro.promofarma.int', 'secret' => null]), $admin);
    expect($provider->refresh()->tested_at)->toBeNull();
});

it('tests a change to the provider in use before saving it', function (): void {
    $sent = fakeProviderMailer();
    $provider = MailProvider::factory()->tested()->create();
    MailSettings::current()->update(['mail_provider_id' => $provider->id]);
    $admin = User::factory()->admin()->create(['email' => 'admin@promofarma.com.br']);

    app(SaveMailProvider::class)->handle($provider, mailProviderData(['host' => 'novo.promofarma.int']), $admin);

    expect($provider->refresh())->host->toBe('novo.promofarma.int')->tested_at->not->toBeNull()
        ->and($sent->messages())->toHaveCount(1)
        ->and($sent->messages()->first()->getEnvelope()->getRecipients()[0]->getAddress())->toBe('admin@promofarma.com.br');
});

it('keeps the provider in use unchanged when the change fails its test', function (): void {
    fakeProviderMailer(new RuntimeException('Connection refused'));
    $provider = MailProvider::factory()->tested()->create(['host' => 'antigo.promofarma.int']);
    MailSettings::current()->update(['mail_provider_id' => $provider->id]);

    expect(fn () => app(SaveMailProvider::class)->handle($provider, mailProviderData(['host' => 'errado']), User::factory()->admin()->create()))
        ->toThrow(MailProviderFailed::class);

    expect($provider->refresh())->host->toBe('antigo.promofarma.int')->tested_at->not->toBeNull();
});
