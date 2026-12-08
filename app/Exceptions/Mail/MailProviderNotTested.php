<?php

declare(strict_types=1);

namespace App\Exceptions\Mail;

use App\Models\MailProvider;

final class MailProviderNotTested extends MailException
{
    public static function for(MailProvider $provider): self
    {
        return new self("Mail provider [{$provider->id}] has not passed a test since its connection changed.");
    }
}
