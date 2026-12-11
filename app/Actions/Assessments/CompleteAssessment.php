<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Data\Youtube\RecommendedVideoData;
use App\Enums\AiLevel;
use App\Exceptions\Assessments\UnknownVideo;
use App\Models\AiAssessment;

/**
 * Ends an assessment with what it concluded.
 */
final readonly class CompleteAssessment
{
    /**
     * @param  list<array{id: string, tip: string}>  $recommendations
     *
     * @throws UnknownVideo
     */
    public function handle(AiAssessment $assessment, AiLevel $level, string $reason, string $interest, array $recommendations): void
    {
        $found = $assessment->found_videos;
        $videos = array_map(
            fn (array $recommendation): RecommendedVideoData => new RecommendedVideoData(
                $found[$recommendation['id']] ?? throw UnknownVideo::withId($recommendation['id']),
                $recommendation['tip'],
            ),
            $recommendations,
        );

        $assessment->update([
            'level' => $level,
            'reason' => $reason,
            'interest' => $interest,
            'videos' => $videos,
            'finished_at' => now(),
        ]);
    }
}
