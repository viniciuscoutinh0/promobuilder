<?php

declare(strict_types=1);

namespace App\Actions\Admin\Ai;

use App\Data\Ai\AiProviderData;
use App\Exceptions\Ai\AiModelCheckFailed;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiSettings;
use App\Models\User;
use App\Services\Ai\ModelCheck;
use Illuminate\Support\Facades\DB;

/**
 * A provider whose connection changes has its models in use checked again before the change counts (ADR 0009).
 */
final readonly class SaveAiProvider
{
    public function __construct(private ModelCheck $check) {}

    /**
     * @throws AiModelCheckFailed
     */
    public function handle(?AiProvider $provider, AiProviderData $data, User $by): AiProvider
    {
        $provider ??= new AiProvider;

        return DB::transaction(fn (): AiProvider => $this->save($provider, $data, $by));
    }

    private function save(AiProvider $provider, AiProviderData $data, User $by): AiProvider
    {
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

        $recheck = $provider->exists && $provider->isDirty(['driver', 'api_key', 'url', 'api_version', 'store']);
        $provider->save();

        if ($recheck) {
            $provider->models()->whereIn('id', AiSettings::current()->modelIds())->get()
                ->each(fn (AiModel $model) => $this->check->check($model->setRelation('provider', $provider)));
        }

        return $provider;
    }
}
