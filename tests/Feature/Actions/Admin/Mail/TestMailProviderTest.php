<?php

declare(strict_types=1);

use App\Actions\Admin\Mail\TestMailProvider;
use App\Exceptions\Mail\MailProviderFailed;
use App\Models\MailProvider;
use App\Models\User;

it('sends the admin a test from the provider and marks it tested', function (): void {
    $sent = fakeProviderMailer();
    $provider = MailProvider::factory()->create(['from_address' => 'apps@promofarma.com.br']);
    $admin = User::factory()->admin()->create(['email' => 'admin@promofarma.com.br']);

    app(TestMailProvider::class)->handle($provider, $admin);

    $message = $sent->messages()->first()->getOriginalMessage();
    expect($provider->refresh()->tested_at)->not->toBeNull()
        ->and($message->getTo()[0]->getAddress())->toBe('admin@promofarma.com.br')
        ->and($message->getFrom()[0]->getAddress())->toBe('apps@promofarma.com.br')
        ->and($message->getSubject())->toContain($provider->name);
});

it('leaves the provider untested when the send fails', function (): void {
    fakeProviderMailer(new RuntimeException('Authentication failed'));
    $provider = MailProvider::factory()->create();

    expect(fn () => app(TestMailProvider::class)->handle($provider, User::factory()->admin()->create()))
        ->toThrow(MailProviderFailed::class, 'Authentication failed');

    expect($provider->refresh()->tested_at)->toBeNull();
});
