<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Actions\Assessments\CompleteAssessment;
use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Enums\AiLevel;
use App\Exceptions\Agent\ToolFailed;
use App\Exceptions\Assessments\UnknownVideo;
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

    public const int MAX_VIDEOS = 5;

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
        return 'Record the person\'s AI level and the videos you recommend, and end the assessment. '
            .'Recommend up to '.self::MAX_VIDEOS.' videos (3 to 5 when the search works), only ids that '.SearchYoutube::NAME.' returned. '
            .'Write your closing message to the person in the same response, before calling it: nothing is said after it.';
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

        try {
            app(CompleteAssessment::class)->handle($this->assessment, $level, $reason, mb_substr($interest, 0, 255), $this->recommendations($request));
        } catch (UnknownVideo) {
            throw ToolFailed::because('recommend only video ids that '.SearchYoutube::NAME.' returned in this assessment.');
        }

        return 'Assessment saved. It has ended.';
    }

    /**
     * @return list<array{id: string, tip: string}>
     */
    private function recommendations(Request $request): array
    {
        $videos = $request['videos'] ?? [];

        if (! is_array($videos) || ! array_is_list($videos) || count($videos) > self::MAX_VIDEOS) {
            throw ToolFailed::because('videos must be a list of at most '.self::MAX_VIDEOS.'.');
        }

        // The same video twice is recommended once.
        return array_values(array_column(array_map(function (mixed $video): array {
            $id = is_array($video) ? trim((string) ($video['id'] ?? '')) : '';
            $tip = is_array($video) ? trim((string) ($video['tip'] ?? '')) : '';

            if ($id === '' || $tip === '') {
                throw ToolFailed::because('each video needs an id and a tip.');
            }

            return ['id' => $id, 'tip' => mb_substr($tip, 0, 300)];
        }, $videos), null, 'id'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'level' => $schema->string()->enum(array_column(AiLevel::cases(), 'value'))->required(),
            'reason' => $schema->string()->description('One or two sentences in Brazilian Portuguese, to the person, on why this level.')->required(),
            'interest' => $schema->string()->description('What the person wants to do with AI, in a few words of Brazilian Portuguese.')->required(),
            'videos' => $schema->array()->items($schema->object([
                'id' => $schema->string()->description('A video id returned by '.SearchYoutube::NAME.'.')->required(),
                'tip' => $schema->string()->description('One sentence in Brazilian Portuguese: what to try in PromoBuilder after watching it.')->required(),
            ]))->description('The recommended videos, best first. Empty only when the search failed.')->required(),
        ];
    }
}
