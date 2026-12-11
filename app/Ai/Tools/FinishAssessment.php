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
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Records what the assessment concluded and its trail of videos by theme, and ends it: the run stops
 * after this call.
 */
final readonly class FinishAssessment implements Tool
{
    use MapsToolErrors;

    public const string NAME = 'finish_assessment';

    public const int MIN_VIDEOS = 10;

    public const int MAX_VIDEOS = 15;

    public function __construct(private AiAssessment $assessment) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return 'Record the person\'s AI level and their trail of videos grouped by theme, and end the assessment. '
            .'The trail has '.self::MIN_VIDEOS.' to '.self::MAX_VIDEOS.' videos (fewer only when the searches did not find that many, none when they failed), only ids that '.SearchYoutube::NAME.' returned. '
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

        $recommendations = array_values(array_column(array_map(function (mixed $video): array {
            $id = is_array($video) ? trim((string) ($video['id'] ?? '')) : '';
            $theme = is_array($video) ? trim((string) ($video['theme'] ?? '')) : '';
            $tip = is_array($video) ? trim((string) ($video['tip'] ?? '')) : '';

            if ($id === '' || $theme === '' || $tip === '') {
                throw ToolFailed::because('each video needs an id, a theme and a tip.');
            }

            return ['id' => $id, 'theme' => mb_substr($theme, 0, 40), 'tip' => mb_substr($tip, 0, 300)];
        }, $videos), null, 'id'));

        // One name per theme, whatever case or spacing the model used for it.
        $themes = [];

        foreach ($recommendations as &$recommendation) {
            $recommendation['theme'] = $themes[mb_strtolower($recommendation['theme'])] ??= $recommendation['theme'];
        }

        unset($recommendation);

        // Fewer only when the searches did not find that many.
        $reachable = min(self::MIN_VIDEOS, count($this->assessment->found_videos));

        if ($recommendations !== [] && count($recommendations) < $reachable) {
            throw ToolFailed::because('the trail needs at least '.$reachable.' different videos from your searches.');
        }

        return $recommendations;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'level' => $schema->string()->enum(array_column(AiLevel::cases(), 'value'))->required(),
            'reason' => $schema->string()->description('One or two sentences in Brazilian Portuguese, to the person, on why this level.')->required(),
            'interest' => $schema->string()->description('What the person wants to do with AI, in a few words of Brazilian Portuguese.')->required(),
            'videos' => $schema->array()->items($schema->object([
                'id' => $schema->string()->description('A video id returned by '.SearchYoutube::NAME.'.')->required(),
                'theme' => $schema->string()->description('The trail theme of the video, a short name in Brazilian Portuguese, e.g. "Prompting" or "Automação". Videos of one theme share the exact same name.')->required(),
                'tip' => $schema->string()->description('One sentence in Brazilian Portuguese: what to try in PromoBuilder after watching it.')->required(),
            ]))->description('The trail, in the order to watch: themes one after the other, each from its first video to its last. Empty only when the search failed.')->required(),
        ];
    }
}
