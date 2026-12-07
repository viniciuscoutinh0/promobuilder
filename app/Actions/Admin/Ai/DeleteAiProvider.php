<?php

declare(strict_types=1);

namespace App\Actions\Admin\Ai;

use App\Exceptions\Ai\AiProviderInUse;
use App\Models\AiProvider;
use App\Models\AiSettings;

/**
 * Its models go with it; answers they gave keep their numbers, with an unknown cost.
 */
final readonly class DeleteAiProvider
{
    /**
     * @throws AiProviderInUse
     */
    public function handle(AiProvider $provider): void
    {
        if ($provider->models()->whereIn('id', AiSettings::current()->modelIds())->exists()) {
            throw AiProviderInUse::for($provider);
        }

        $provider->delete();
    }
}
