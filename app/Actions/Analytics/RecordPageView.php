<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Models\AppPageView;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Counts one route a person opened in a published app (docs/design.md, "Análises"). People of the
 * project are left out, so the numbers show its real use. An anonymous visitor of a public app (ADR
 * 0024) counts by the hash of a random cookie.
 */
final readonly class RecordPageView
{
    private const int MAX_PATH = 255;

    /**
     * @param  User|string  $viewer  the person, or the cookie hash of an anonymous visitor
     */
    public function handle(Project $project, User|string $viewer, string $path, CarbonImmutable $at): void
    {
        $user = $viewer instanceof User ? $viewer : null;

        if ($user !== null && ($project->owner_id === $user->id || $project->members()->where('user_id', $user->id)->exists())) {
            return;
        }

        $last = AppPageView::query()
            ->where('project_id', $project->id)
            ->when($user, fn ($query) => $query->where('user_id', $user?->id), fn ($query) => $query->whereNull('user_id')->where('visitor', $viewer))
            ->latest('viewed_at')
            ->value('viewed_at');

        AppPageView::query()->create([
            'project_id' => $project->id,
            'user_id' => $user?->id,
            'visitor' => $user === null ? $viewer : null,
            'department' => $user?->department,
            'path' => $this->page($path),
            'day' => $at->setTimezone(AppPageView::TIMEZONE)->toDateString(),
            'starts_visit' => $last === null || CarbonImmutable::parse($last)->addMinutes(AppPageView::VISIT_GAP_MINUTES)->lt($at),
            'viewed_at' => $at,
        ]);
    }

    /**
     * The page a path belongs to: no query or hash, and ids (numbers, UUIDs, ULIDs, long tokens) as ":id".
     */
    private function page(string $path): string
    {
        $path = (string) Str::of($path)->before('?')->before('#');
        $segments = array_filter(explode('/', $path), fn (string $segment): bool => $segment !== '');
        $segments = array_map(
            fn (string $segment): string => preg_match('/^\d+$|^(?=.*\d)[0-9a-z-]{16,}$/i', $segment) === 1 ? ':id' : $segment,
            $segments,
        );

        return mb_substr('/'.implode('/', $segments), 0, self::MAX_PATH);
    }
}
