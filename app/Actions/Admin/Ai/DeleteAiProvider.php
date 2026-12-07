<?php

declare(strict_types=1);

namespace App\Actions\Admin\Ai;

use App\Exceptions\Ai\AiProviderInUse;
use App\Models\AiProvider;
use App\Queries\Ai\ModelsInUseQuery;
use Illuminate\Support\Facades\DB;

/**
 * Its models go with it; answers they gave keep their numbers, with an unknown cost.
 */
final readonly class DeleteAiProvider
{
    public function __construct(private ModelsInUseQuery $inUse) {}

    /**
     * @throws AiProviderInUse
     */
    public function handle(AiProvider $provider): void
    {
        DB::transaction(function () use ($provider): void {
            if ($provider->models()->whereIn('id', $this->inUse->handle())->exists()) {
                throw AiProviderInUse::for($provider);
            }

            $provider->delete();
        });
    }
}
