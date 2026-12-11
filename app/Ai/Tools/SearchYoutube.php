<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Actions\Assessments\RecordFoundVideos;
use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Data\Youtube\YoutubeVideoData;
use App\Exceptions\Agent\ToolFailed;
use App\Exceptions\Youtube\YoutubeUnavailable;
use App\Models\AiAssessment;
use App\Services\Youtube\YoutubeClient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

/**
 * Searches YouTube for videos the assessment may recommend: only what a search found can be.
 */
final class SearchYoutube implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'search_youtube';

    /** Per answer: the whole platform shares a daily quota of about 100 searches. */
    public const int MAX_SEARCHES = 3;

    private int $searches = 0;

    public function __construct(private readonly AiAssessment $assessment, private readonly YoutubeClient $youtube) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function activityLabel(array $arguments): string
    {
        return 'Buscando vídeos';
    }

    public function description(): string
    {
        return 'Search YouTube for Brazilian Portuguese videos of 4 to 20 minutes. Returns their ids, titles and channels. '
            .'At most '.self::MAX_SEARCHES.' searches per answer.';
    }

    private function run(Request $request): string
    {
        $query = trim((string) ($request['query'] ?? ''));

        if ($query === '') {
            throw ToolFailed::because('query is required.');
        }

        if (++$this->searches > self::MAX_SEARCHES) {
            throw ToolFailed::because('no more searches in this answer. Recommend from what you found.');
        }

        try {
            $videos = $this->youtube->search(mb_substr($query, 0, 200));
        } catch (YoutubeUnavailable $exception) {
            report($exception);

            throw ToolFailed::because('the search is unavailable right now. Finish the assessment without videos and tell the person to redo it later to get them.');
        }

        app(RecordFoundVideos::class)->handle($this->assessment, $videos);

        return json_encode(array_map(fn (YoutubeVideoData $video): array => [
            'id' => $video->id,
            'title' => $video->title,
            'channel' => $video->channel,
        ], $videos), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('What to search, in Brazilian Portuguese, e.g. "como escrever prompts para iniciantes".')->required(),
        ];
    }
}
