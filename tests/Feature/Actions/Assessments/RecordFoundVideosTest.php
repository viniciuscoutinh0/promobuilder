<?php

declare(strict_types=1);

use App\Actions\Assessments\RecordFoundVideos;
use App\Data\Youtube\YoutubeVideoData;
use App\Models\AiAssessment;

it('adds the videos of each search to those found before', function (): void {
    $assessment = AiAssessment::factory()->create();

    app(RecordFoundVideos::class)->handle($assessment, [new YoutubeVideoData('a', 'A', 'Canal', null)]);
    app(RecordFoundVideos::class)->handle($assessment, [new YoutubeVideoData('b', 'B', 'Canal', 'https://i.ytimg.com/b.jpg')]);

    expect(array_keys($assessment->refresh()->found_videos))->toBe(['a', 'b'])
        ->and($assessment->found_videos['b']['thumbnail_url'])->toBe('https://i.ytimg.com/b.jpg');
});
