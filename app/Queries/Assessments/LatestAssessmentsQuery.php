<?php

declare(strict_types=1);

namespace App\Queries\Assessments;

use App\Enums\AiLevel;
use App\Models\AiAssessment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Each person's latest finished assessment, the one that counts, newest first.
 */
final readonly class LatestAssessmentsQuery
{
    /**
     * @return LengthAwarePaginator<int, AiAssessment>
     */
    public function handle(?AiLevel $level): LengthAwarePaginator
    {
        return AiAssessment::query()
            ->with('user')
            ->whereIn('id', AiAssessment::query()->finished()->selectRaw('max(id)')->groupBy('user_id'))
            ->when($level !== null, fn ($query) => $query->where('level', $level?->value))
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->paginate(25);
    }
}
