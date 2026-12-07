<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Ai\Agents\ModelCheckAgent;
use App\Ai\Tools\ReportCheck;
use App\Exceptions\Ai\AiModelCheckFailed;
use App\Models\AiModel;
use Laravel\Ai\Responses\Data\ToolCall;
use Throwable;

/**
 * Calls a model the way the agent will: with a tool it must use (ADR 0009).
 */
final readonly class ModelCheck
{
    public function __construct(private AiProviders $providers) {}

    /**
     * @throws AiModelCheckFailed
     */
    public function check(AiModel $model): void
    {
        $agentModel = $this->providers->register($model);

        try {
            $response = (new ModelCheckAgent)->prompt('Run the check.', provider: $agentModel->provider, model: $agentModel->model);
        } catch (Throwable $exception) {
            throw AiModelCheckFailed::because($model, $exception);
        }

        if (! $response->toolCalls->contains(fn (ToolCall $call): bool => $call->name === ReportCheck::NAME)) {
            throw AiModelCheckFailed::withoutToolCall($model);
        }
    }
}
