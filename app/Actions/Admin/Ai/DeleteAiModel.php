<?php

declare(strict_types=1);

namespace App\Actions\Admin\Ai;

use App\Exceptions\Ai\AiModelInUse;
use App\Models\AiModel;
use App\Queries\Ai\ModelsInUseQuery;
use Illuminate\Support\Facades\DB;

final readonly class DeleteAiModel
{
    public function __construct(private ModelsInUseQuery $inUse) {}

    /**
     * @throws AiModelInUse
     */
    public function handle(AiModel $model): void
    {
        DB::transaction(function () use ($model): void {
            if (in_array($model->id, $this->inUse->handle(), true)) {
                throw AiModelInUse::for($model);
            }

            $model->delete();
        });
    }
}
