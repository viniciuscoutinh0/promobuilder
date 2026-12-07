<?php

declare(strict_types=1);

namespace App\Data\Ai;

/**
 * A configured model, ready for a laravel/ai call: the provider is registered under $provider.
 */
final readonly class AgentModelData
{
    public function __construct(
        public string $provider,
        public string $model,
        public int $aiProviderId,
        public int $aiModelId,
    ) {}
}
