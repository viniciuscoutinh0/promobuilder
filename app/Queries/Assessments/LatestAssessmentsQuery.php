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
    public function handle(?AiLevel $level, int $perPage = 25): LengthAwarePaginator
    {
        return AiAssessment::query()
            ->with('user:id,name,email,department,job_title')
            ->whereIn('id', AiAssessment::query()->selectRaw('max(id)')->whereNotNull('finished_at')->groupBy('user_id'))
            ->when($level !== null, fn ($query) => $query->where('level', $level?->value))
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }
}
