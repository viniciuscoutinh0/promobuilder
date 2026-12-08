<?php

declare(strict_types=1);

namespace App\Actions\Admin\Mail;

use App\Exceptions\Mail\MailProviderFailed;
use App\Mail\MailProviderCheck;
use App\Models\MailProvider;
use App\Models\User;
use App\Services\Mail\ProviderMailer;

/**
 * Sends the admin a test through the provider; only a provider that passed may be put in use (ADR 0012).
 */
final readonly class TestMailProvider
{
    public function __construct(private ProviderMailer $mailer) {}

    /**
     * @throws MailProviderFailed
     */
    public function handle(MailProvider $provider, User $admin): void
    {
        $this->mailer->send($provider, (new MailProviderCheck($provider))->to($admin->email, $admin->name));

        if ($provider->exists) {
            $provider->forceFill(['tested_at' => now()])->save();
        } else {
            $provider->tested_at = now();
        }
    }
}
