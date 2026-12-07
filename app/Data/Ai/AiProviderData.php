<?php

declare(strict_types=1);

namespace App\Data\Ai;

use App\Enums\AiDriver;

final readonly class AiProviderData
{
    public function __construct(
        public string $name,
        public AiDriver $driver,
        /** Null keeps the stored key. */
        public ?string $apiKey,
        public ?string $url,
        public ?string $apiVersion,
        public bool $store,
    ) {}
}
