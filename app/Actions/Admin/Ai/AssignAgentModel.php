<?php

declare(strict_types=1);

namespace App\Actions\Admin\Ai;

use App\Enums\AgentModelRole;
use App\Exceptions\Ai\AiModelCheckFailed;
use App\Models\AiModel;
use App\Models\AiSettings;
use App\Models\User;
use App\Services\Ai\ModelCheck;

/**
 * Puts a model to use only after it passed the check: a model that cannot call tools would fail
 * every answer (ADR 0009).
 */
final readonly class AssignAgentModel
{
    public function __construct(private ModelCheck $check) {}

    /**
     * @throws AiModelCheckFailed
     */
    public function handle(AgentModelRole $role, ?AiModel $model, User $by): void
    {
        if ($model !== null) {
            $this->check->check($model);
        }

        $settings = AiSettings::query()->first() ?? new AiSettings;
        $settings->fill([$role->column() => $model?->id, 'updated_by' => $by->id])->save();
    }
}
