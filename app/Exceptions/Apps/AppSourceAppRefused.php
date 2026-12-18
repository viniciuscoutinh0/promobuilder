<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

/**
 * Why a deck cannot read the app it was made from (ADR 0025), with a code of its own per reason: the
 * deck's slides turn each into a line the reader can act on.
 */
final class AppSourceAppRefused extends AppException
{
    private function __construct(string $message, private readonly string $reason)
    {
        parent::__construct($message);
    }

    public static function noAccess(): self
    {
        return new self('This person may not open the app the deck was made from.', 'source_app_no_access');
    }

    public static function notPublished(): self
    {
        return new self('The app the deck was made from is not published.', 'source_app_not_published');
    }

    public function status(): int
    {
        return 403;
    }

    public function errorCode(): string
    {
        return $this->reason;
    }
}
