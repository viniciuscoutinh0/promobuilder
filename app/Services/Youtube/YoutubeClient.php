<?php

declare(strict_types=1);

namespace App\Services\Youtube;

use App\Data\Youtube\YoutubeVideoData;
use App\Exceptions\Youtube\YoutubeUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Searches the YouTube Data API. Each search costs 100 of the 10,000 daily quota units.
 */
final readonly class YoutubeClient
{
    /** The most one search returns for its fixed cost: one search fills a theme of the trail. */
    private const int RESULTS = 20;

    /**
     * Brazilian, safe, embeddable videos of 4 to 20 minutes: no Shorts, no long lives.
     *
     * @return list<YoutubeVideoData>
     *
     * @throws YoutubeUnavailable
     */
    public function search(string $query): array
    {
        // Agents repeat the same searches; a repeat within the week spends no quota.
        $found = Cache::remember('youtube-search:'.md5(mb_strtolower($query)), now()->addDays(7), fn (): array => array_map(
            fn (YoutubeVideoData $video): array => $video->toArray(),
            $this->fetch($query),
        ));

        return array_map(YoutubeVideoData::fromArray(...), $found);
    }

    /**
     * @return list<YoutubeVideoData>
     *
     * @throws YoutubeUnavailable
     */
    private function fetch(string $query): array
    {
        try {
            $response = Http::baseUrl((string) config('services.youtube.base_url'))
                ->timeout((int) config('services.youtube.timeout'))
                ->acceptJson()
                ->get('/search', [
                    'key' => config('services.youtube.key'),
                    'part' => 'snippet',
                    'type' => 'video',
                    'q' => $query,
                    'maxResults' => self::RESULTS,
                    'relevanceLanguage' => 'pt',
                    'regionCode' => 'BR',
                    'safeSearch' => 'strict',
                    'videoDuration' => 'medium',
                    'videoEmbeddable' => 'true',
                ]);
        } catch (ConnectionException $exception) {
            // The cURL message carries the URL, key included; it goes to the log.
            throw YoutubeUnavailable::because(str_replace((string) config('services.youtube.key'), '[key]', $exception->getMessage()));
        }

        if ($response->failed()) {
            // The body names the reason (quotaExceeded, keyInvalid) and never echoes the key.
            throw YoutubeUnavailable::because("HTTP {$response->status()} ".(string) $response->json('error.message'));
        }

        return array_values(array_filter(array_map(
            fn (mixed $item): ?YoutubeVideoData => is_array($item) ? YoutubeVideoData::fromSearchItem($item) : null,
            (array) $response->json('items', []),
        )));
    }
}
