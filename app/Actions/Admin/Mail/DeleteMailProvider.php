<?php

declare(strict_types=1);

namespace App\Actions\Admin\Mail;

use App\Exceptions\Mail\MailProviderInUse;
use App\Models\MailProvider;
use App\Models\MailSettings;

final readonly class DeleteMailProvider
{
    /**
     * @throws MailProviderInUse
     */
    public function handle(MailProvider $provider): void
    {
        if (MailSettings::current()->uses($provider)) {
            throw MailProviderInUse::for($provider);
        }

        $provider->delete();
    }
}
