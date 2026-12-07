<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Data\Ai\AgentModelData;
use App\Models\AiModel;
use App\Models\AiProvider;
use Laravel\Ai\Ai;

/**
 * Hands the providers stored in the database to laravel/ai (ADR 0009). Registered again before each
 * call, in the process that makes it, so a changed key or model counts from the next answer on.
 */
final readonly class AiProviders
{
    public function register(AiModel $model): AgentModelData
    {
        $provider = $model->provider;

        Ai::build($this->config($provider));

        return new AgentModelData($provider->sdkName(), $model->name, $provider->id, $model->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function config(AiProvider $provider): array
    {
        return array_filter([
            'name' => $provider->sdkName(),
            'driver' => $provider->driver->value,
            // The SDK reads the key unconditionally; a keyless local endpoint gets an empty one.
            'key' => (string) $provider->api_key,
            'url' => $provider->url,
            'api_version' => $provider->driver->hasApiVersion() ? $provider->api_version : null,
            'store' => $provider->driver->hasStore() ? $provider->store : null,
        ], fn (mixed $value): bool => $value !== null);
    }
}
