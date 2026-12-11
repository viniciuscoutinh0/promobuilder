<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Actions\Nakanos\RecordNakanoTransaction;
use App\Data\Youtube\RecommendedVideoData;
use App\Enums\AiLevel;
use App\Enums\NakanoTransactionKind;
use App\Exceptions\Assessments\UnknownVideo;
use App\Models\AiAssessment;
use Illuminate\Support\Facades\DB;

/**
 * Ends an assessment with what it concluded; the person's first conclusion earns them nakanos.
 */
final readonly class CompleteAssessment
{
    public function __construct(private RecordNakanoTransaction $recordNakanos) {}

    /**
     * @param  list<array{id: string, theme: string, tip: string}>  $recommendations
     *
     * @throws UnknownVideo
     */
    public function handle(AiAssessment $assessment, AiLevel $level, string $reason, string $interest, array $recommendations): void
    {
        $found = $assessment->found_videos;
        $videos = array_map(
            fn (array $recommendation): RecommendedVideoData => new RecommendedVideoData(
                $found[$recommendation['id']] ?? throw UnknownVideo::withId($recommendation['id']),
                $recommendation['theme'],
                $recommendation['tip'],
            ),
            $recommendations,
        );

        DB::transaction(function () use ($assessment, $level, $reason, $interest, $videos): void {
            // A second call, such as two finish_assessment calls in one response, must not pay the reward again.
            if (AiAssessment::query()->lockForUpdate()->findOrFail($assessment->id)->isFinished()) {
                return;
            }

            $assessment->update([
                'level' => $level,
                'reason' => $reason,
                'interest' => $interest,
                'videos' => $videos,
                'finished_at' => now(),
            ]);

            if ($assessment->earnedReward()) {
                $this->recordNakanos->handle($assessment->user, AiAssessment::REWARD_NAKANOS, NakanoTransactionKind::AiAssessment);
            }
        });
    }
}
