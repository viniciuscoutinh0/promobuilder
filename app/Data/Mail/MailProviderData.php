<?php

declare(strict_types=1);

namespace App\Data\Mail;

use App\Enums\MailDriver;

final readonly class MailProviderData
{
    public function __construct(
        public string $name,
        public MailDriver $driver,
        public string $fromAddress,
        public ?string $host = null,
        public ?int $port = null,
        public ?string $username = null,
        public ?string $accessKeyId = null,
        public ?string $region = null,
        /** Null keeps the stored one. */
        public ?string $secret = null,
    ) {}
}
