<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Data\Youtube\YoutubeVideoData;
use App\Models\AiAssessment;

/**
 * Keeps what a search of the assessment returned: only these videos may be recommended.
 */
final readonly class RecordFoundVideos
{
    /**
     * @param  list<YoutubeVideoData>  $videos
     */
    public function handle(AiAssessment $assessment, array $videos): void
    {
        $found = $assessment->found_videos ?? [];

        foreach ($videos as $video) {
            $found[$video->id] = $video->toArray();
        }

        $assessment->update(['found_videos' => $found]);
    }
}
