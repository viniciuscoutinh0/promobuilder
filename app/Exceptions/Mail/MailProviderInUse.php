<?php

declare(strict_types=1);

namespace App\Exceptions\Mail;

use App\Models\MailProvider;

final class MailProviderInUse extends MailException
{
    public static function for(MailProvider $provider): self
    {
        return new self("Mail provider [{$provider->id}] is the one in use.");
    }
}
