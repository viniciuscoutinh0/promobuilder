<?php

declare(strict_types=1);

namespace App\Exceptions\Publishing;

final class AppAccessDenied extends PublishingException
{
    public static function notPublished(): self
    {
        return new self('The app is not published.');
    }

    public static function notAllowed(): self
    {
        return new self('User may not open this app.');
    }
}
