<?php

declare(strict_types=1);

namespace App\Actions\Admin\Ai;

use App\Data\Ai\AiProviderData;
use App\Models\AiProvider;
use App\Models\User;

final readonly class SaveAiProvider
{
    public function handle(?AiProvider $provider, AiProviderData $data, User $by): AiProvider
    {
        $provider ??= new AiProvider;

        $provider->fill([
            'name' => $data->name,
            'driver' => $data->driver,
            'url' => $data->url,
            // Options of another driver would reach the SDK as noise: kept only where they mean something.
            'api_version' => $data->driver->hasApiVersion() ? $data->apiVersion : null,
            'store' => $data->driver->hasStore() && $data->store,
            'updated_by' => $by->id,
        ]);

        if ($data->apiKey !== null) {
            $provider->api_key = $data->apiKey;
        }

        $provider->save();

        return $provider;
    }
}
