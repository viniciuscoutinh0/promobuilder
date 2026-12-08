<?php

declare(strict_types=1);

namespace App\Exceptions\Mail;

use App\Models\MailProvider;
use Throwable;

final class MailProviderFailed extends MailException
{
    public static function because(MailProvider $provider, Throwable $previous): self
    {
        return new self("Mail provider [{$provider->id}] failed to send: {$previous->getMessage()}", previous: $previous);
    }
}
