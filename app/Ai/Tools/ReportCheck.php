<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * The one tool of the model check: a model that calls it can drive the agent's tools.
 */
final readonly class ReportCheck implements Tool
{
    public const string NAME = 'report_check';

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return 'Report that the check ran.';
    }

    public function handle(Request $request): string
    {
        return 'ok';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['ok'])->required(),
        ];
    }
}
