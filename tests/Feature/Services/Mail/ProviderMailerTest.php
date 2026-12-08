<?php

declare(strict_types=1);

use App\Enums\MailDriver;
use App\Models\MailProvider;
use App\Services\Mail\ProviderMailer;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Mail\Transport\SesTransport;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

it('builds the transport of each driver from the database, not from MAIL_*', function (MailDriver $driver, array $attributes, string $transport): void {
    config()->set('mail.mailers.smtp.host', 'platform-smtp');
    $provider = MailProvider::factory()->make(['driver' => $driver, ...$attributes]);

    $built = app(ProviderMailer::class)->mailer($provider)->getSymfonyTransport();

    expect($built)->toBeInstanceOf($transport);
    if ($built instanceof EsmtpTransport) {
        expect($built->getStream()->getHost())->toBe('smtp.apps.int')
            ->and($built->getStream()->getPort())->toBe(2525)
            ->and($built->getUsername())->toBe('apps')
            ->and($built->getPassword())->toBe('segredo');
    }
})->with([
    'SMTP' => [MailDriver::Smtp, ['host' => 'smtp.apps.int', 'port' => 2525, 'username' => 'apps', 'secret' => 'segredo'], EsmtpTransport::class],
    'Resend' => [MailDriver::Resend, ['secret' => 're_123'], ResendTransport::class],
    'SES' => [MailDriver::Ses, ['access_key_id' => 'AKIA1', 'secret' => 'segredo', 'region' => 'sa-east-1'], SesTransport::class],
]);
