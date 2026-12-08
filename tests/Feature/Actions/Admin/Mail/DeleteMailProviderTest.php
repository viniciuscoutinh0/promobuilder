<?php

declare(strict_types=1);

use App\Actions\Admin\Mail\DeleteMailProvider;
use App\Exceptions\Mail\MailProviderInUse;
use App\Models\MailProvider;
use App\Models\MailSettings;

it('deletes a provider that is not in use', function (): void {
    $provider = MailProvider::factory()->create();

    app(DeleteMailProvider::class)->handle($provider);

    expect(MailProvider::query()->count())->toBe(0);
});

it('refuses to delete the provider in use', function (): void {
    $provider = MailProvider::factory()->tested()->create();
    MailSettings::current()->update(['mail_provider_id' => $provider->id]);

    expect(fn () => app(DeleteMailProvider::class)->handle($provider))->toThrow(MailProviderInUse::class);

    expect(MailProvider::query()->count())->toBe(1);
});
