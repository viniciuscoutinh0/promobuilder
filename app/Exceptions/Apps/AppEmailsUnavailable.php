<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

/**
 * The app cannot send emails at all right now (ADR 0012).
 */
final class AppEmailsUnavailable extends AppException
{
    private function __construct(string $message, private readonly int $httpStatus, private readonly string $appCode)
    {
        parent::__construct($message);
    }

    public static function disabled(): self
    {
        return new self('The app\'s emails are off. The project owner turns them on in PromoBuilder (Mais → E-mails).', 403, 'emails_disabled');
    }

    public static function notConfigured(): self
    {
        return new self('The PromoBuilder admins have not configured the apps\' emails yet.', 503, 'emails_not_configured');
    }

    public function status(): int
    {
        return $this->httpStatus;
    }

    public function errorCode(): string
    {
        return $this->appCode;
    }
}
