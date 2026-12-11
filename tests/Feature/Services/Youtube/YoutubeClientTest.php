<?php

declare(strict_types=1);

use App\Exceptions\Youtube\YoutubeUnavailable;
use App\Services\Youtube\YoutubeClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('searches Brazilian, safe, medium length videos and returns them', function (): void {
    Http::fake(['www.googleapis.com/youtube/v3/search*' => Http::response(['items' => [[
        'id' => ['kind' => 'youtube#video', 'videoId' => 'abc123'],
        'snippet' => [
            'title' => 'Como escrever bons prompts &#39;na prática&#39;',
            'channelTitle' => 'Canal IA',
            'thumbnails' => ['medium' => ['url' => 'https://i.ytimg.com/vi/abc123/mqdefault.jpg']],
        ],
    ]]])]);

    $videos = app(YoutubeClient::class)->search('prompts para iniciantes');

    expect($videos)->toHaveCount(1)
        ->and($videos[0]->id)->toBe('abc123')
        ->and($videos[0]->title)->toBe("Como escrever bons prompts 'na prática'")
        ->and($videos[0]->channel)->toBe('Canal IA')
        ->and($videos[0]->thumbnailUrl)->toBe('https://i.ytimg.com/vi/abc123/mqdefault.jpg');
    Http::assertSent(fn (Request $request): bool => $request['q'] === 'prompts para iniciantes'
        && $request['key'] === 'test-key'
        && $request['type'] === 'video'
        && $request['relevanceLanguage'] === 'pt'
        && $request['regionCode'] === 'BR'
        && $request['safeSearch'] === 'strict'
        && $request['videoDuration'] === 'medium'
        && $request['videoEmbeddable'] === 'true');
});

it('skips results without a video id', function (): void {
    Http::fake(['www.googleapis.com/*' => Http::response(['items' => [['id' => ['kind' => 'youtube#channel'], 'snippet' => []]]])]);

    expect(app(YoutubeClient::class)->search('ia'))->toBe([]);
});

it('fails as unavailable when the API refuses the search', function (int $status): void {
    Http::fake(['www.googleapis.com/*' => Http::response(['error' => ['message' => 'quotaExceeded']], $status)]);

    expect(fn () => app(YoutubeClient::class)->search('ia'))->toThrow(YoutubeUnavailable::class);
})->with([403, 500]);

it('fails as unavailable when the API cannot be reached', function (): void {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    expect(fn () => app(YoutubeClient::class)->search('ia'))->toThrow(YoutubeUnavailable::class);
});

it('keeps the key out of the failure message', function (): void {
    Http::fake(fn () => throw new ConnectionException('cURL error 28 for https://www.googleapis.com/youtube/v3/search?key=test-key&q=ia'));

    try {
        app(YoutubeClient::class)->search('ia');
    } catch (YoutubeUnavailable $exception) {
        expect($exception->getMessage())->not->toContain('test-key')->toContain('[key]');

        return;
    }

    $this->fail('YoutubeUnavailable was not thrown.');
});

it('answers a repeated search from the cache, spending no quota', function (): void {
    Http::fake(['www.googleapis.com/*' => Http::response(['items' => [['id' => ['videoId' => 'abc'], 'snippet' => ['title' => 'IA', 'channelTitle' => 'Canal']]]])]);

    app(YoutubeClient::class)->search('Prompts');
    $videos = app(YoutubeClient::class)->search('prompts');

    expect($videos[0]->id)->toBe('abc');
    Http::assertSentCount(1);
});

it('does not cache a failed search', function (): void {
    Http::fakeSequence('www.googleapis.com/*')
        ->push(['error' => ['message' => 'quotaExceeded']], 403)
        ->push(['items' => [['id' => ['videoId' => 'abc'], 'snippet' => []]]]);

    expect(fn () => app(YoutubeClient::class)->search('ia'))->toThrow(YoutubeUnavailable::class)
        ->and(app(YoutubeClient::class)->search('ia'))->toHaveCount(1);
});
