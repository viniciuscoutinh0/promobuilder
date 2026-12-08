<?php

declare(strict_types=1);

namespace App\Exceptions\Mail;

final class AppEmailsNotConfigured extends MailException
{
    public static function noProvider(): self
    {
        return new self('No mail provider is in use: the admins have not configured the apps\' emails.');
    }
}
