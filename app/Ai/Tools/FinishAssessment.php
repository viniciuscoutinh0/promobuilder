<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Actions\Assessments\CompleteAssessment;
use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Enums\AiLevel;
use App\Exceptions\Agent\ToolFailed;
use App\Models\AiAssessment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

/**
 * Records what the assessment concluded and ends it: the run stops after this call.
 */
final readonly class FinishAssessment implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'finish_assessment';

    public function __construct(private AiAssessment $assessment) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function activityLabel(array $arguments): string
    {
        return 'Concluindo a avaliação';
    }

    public function description(): string
    {
        return 'Record the person\'s AI level and end the assessment. Write your closing message to the person in the same response, before calling it: nothing is said after it.';
    }

    private function run(Request $request): string
    {
        $level = AiLevel::tryFrom((string) ($request['level'] ?? ''))
            ?? throw ToolFailed::because('level must be one of: '.implode(', ', array_column(AiLevel::cases(), 'value')).'.');
        $reason = trim((string) ($request['reason'] ?? ''));
        $interest = trim((string) ($request['interest'] ?? ''));

        if ($reason === '' || $interest === '') {
            throw ToolFailed::because('reason and interest are required.');
        }

        app(CompleteAssessment::class)->handle($this->assessment, $level, $reason, mb_substr($interest, 0, 255));

        return 'Assessment saved. It has ended.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'level' => $schema->string()->enum(array_column(AiLevel::cases(), 'value'))->required(),
            'reason' => $schema->string()->description('One or two sentences in Brazilian Portuguese, to the person, on why this level.')->required(),
            'interest' => $schema->string()->description('What the person wants to do with AI, in a few words of Brazilian Portuguese.')->required(),
        ];
    }
}
