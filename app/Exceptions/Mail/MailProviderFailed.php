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

    /**
     * What the provider answered, for the admin who set it up to act on.
     */
    public function reply(): string
    {
        return mb_strimwidth((string) $this->getPrevious()?->getMessage(), 0, 300, '…');
    }
}
