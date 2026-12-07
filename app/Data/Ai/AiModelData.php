<?php

declare(strict_types=1);

namespace App\Data\Ai;

/**
 * Prices are USD per million tokens, as decimal strings; null when not known.
 */
final readonly class AiModelData
{
    public function __construct(
        public int $aiProviderId,
        public string $name,
        public ?string $inputPrice,
        public ?string $cacheReadPrice,
        public ?string $cacheWritePrice,
        public ?string $outputPrice,
    ) {}
}
