<?php

declare(strict_types=1);

namespace App\Queries\Decks;

use App\Enums\AppAccess;
use App\Enums\ProjectRole;
use App\Models\DeckSchedule;
use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who may receive a deck by email: only people who already open the published deck (ADR 0017).
 */
final readonly class DeckAudienceQuery
{
    /**
     * People a schedule may name.
     *
     * @return Builder<User>
     */
    public function users(Project $project): Builder
    {
        if ($project->app_access === AppAccess::Company) {
            return User::query();
        }

        return User::query()->where(fn (Builder $query) => $query
            ->where('is_admin', true)
            ->orWhere('id', $project->owner_id)
            ->orWhereHas('projectMemberships', fn (Builder $members) => $members->where('project_id', $project->id)->where('role', '!=', ProjectRole::Viewer->value))
            ->orWhereHas('appProjects', fn (Builder $projects) => $projects->whereKey($project->id))
            ->orWhereHas('groups', fn (Builder $groups) => $groups->whereHas('appProjects', fn (Builder $projects) => $projects->whereKey($project->id))));
    }

    /**
     * Groups a schedule may name: all of them when the whole company opens the deck.
     *
     * @return Builder<Group>
     */
    public function groups(Project $project): Builder
    {
        return $project->app_access === AppAccess::Company ? Group::query() : Group::query()->whereHas('appProjects', fn (Builder $projects) => $projects->whereKey($project->id));
    }

    /**
     * The people a delivery goes to now: the schedule's people and the members of its groups who
     * still open the deck, once each.
     *
     * @return Collection<int, User>
     */
    public function recipients(DeckSchedule $schedule): Collection
    {
        $project = $schedule->project;
        $named = User::query()
            ->where(fn (Builder $query) => $query
                ->whereHas('deckSchedules', fn (Builder $schedules) => $schedules->whereKey($schedule->id))
                ->orWhereHas('groups', fn (Builder $groups) => $groups->whereHas('deckSchedules', fn (Builder $schedules) => $schedules->whereKey($schedule->id))))
            ->orderBy('id')
            ->get();

        return $named->filter(fn (User $user): bool => $user->can('openApp', $project))->values();
    }
}
