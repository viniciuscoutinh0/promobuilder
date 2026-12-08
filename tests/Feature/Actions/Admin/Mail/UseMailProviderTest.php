<?php

declare(strict_types=1);

use App\Actions\Admin\Mail\UseMailProvider;
use App\Exceptions\Mail\MailProviderNotTested;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\User;

it('puts a tested provider in use and can turn sending off again', function (): void {
    $provider = MailProvider::factory()->tested()->create();
    $admin = User::factory()->admin()->create();

    app(UseMailProvider::class)->handle($provider, $admin);
    expect(MailSettings::current())->mail_provider_id->toBe($provider->id)->updated_by->toBe($admin->id);

    app(UseMailProvider::class)->handle(null, $admin);
    expect(MailSettings::current()->mail_provider_id)->toBeNull();
});

it('refuses a provider that has not passed a test', function (): void {
    $provider = MailProvider::factory()->create();

    expect(fn () => app(UseMailProvider::class)->handle($provider, User::factory()->admin()->create()))
        ->toThrow(MailProviderNotTested::class);

    expect(MailSettings::current()->mail_provider_id)->toBeNull();
});
