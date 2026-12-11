<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Enums\AiLevel;
use App\Exceptions\Assessments\UnknownVideo;
use App\Models\AiAssessment;

/**
 * Ends an assessment with what it concluded. No level means it ended without a conclusion.
 */
final readonly class CompleteAssessment
{
    /**
     * Each recommended video is stored as its search returned it, with the agent's tip.
     *
     * @param  list<array{id: string, tip: string}>  $recommendations
     *
     * @throws UnknownVideo
     */
    public function handle(AiAssessment $assessment, ?AiLevel $level, ?string $reason = null, ?string $interest = null, array $recommendations = []): void
    {
        $found = $assessment->found_videos ?? [];
        $videos = array_map(
            fn (array $recommendation): array => [
                ...($found[$recommendation['id']] ?? throw UnknownVideo::withId($recommendation['id'])),
                'tip' => $recommendation['tip'],
            ],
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
