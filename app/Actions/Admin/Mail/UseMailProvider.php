<?php

declare(strict_types=1);

namespace App\Actions\Admin\Mail;

use App\Exceptions\Mail\MailProviderNotTested;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\User;

/**
 * Puts a tested provider in use for every app, or none: the apps then cannot send (ADR 0012).
 */
final readonly class UseMailProvider
{
    /**
     * @throws MailProviderNotTested
     */
    public function handle(?MailProvider $provider, User $by): void
    {
        if ($provider !== null && ! $provider->isTested()) {
            throw MailProviderNotTested::for($provider);
        }

        MailSettings::current()->update(['mail_provider_id' => $provider?->id, 'updated_by' => $by->id]);
    }
}
