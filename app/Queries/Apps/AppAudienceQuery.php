<?php

declare(strict_types=1);

namespace App\Queries\Apps;

use App\Enums\AppAccess;
use App\Enums\ProjectRole;
use App\Models\DeckSchedule;
use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who opens a published project, app or deck: the one rule behind the openApp ability and the
 * people a deck schedule may send to (ADR 0017).
 */
final readonly class AppAudienceQuery
{
    public function opens(User $user, Project $project): bool
    {
        return $user->is_admin || $project->app_access === AppAccess::Company || $this->users($project)->whereKey($user->id)->exists();
    }

    /**
     * Admins, the owner and editors, and the people and groups the owner chose; everyone when the
     * whole company opens it. Viewers of the project only when chosen.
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
            ->orWhereKey($project->owner_id)
            ->orWhereHas('projectMemberships', fn (Builder $members) => $members->where('project_id', $project->id)->whereIn('role', ProjectRole::editing()))
            ->orWhereIn('users.id', $project->appUsers()->select('users.id'))
            ->orWhereHas('groups', fn (Builder $groups) => $groups->whereIn('groups.id', $project->appGroups()->select('groups.id'))));
    }

    /**
     * @return Builder<Group>
     */
    public function groups(Project $project): Builder
    {
        $groups = Group::query();

        return $project->app_access === AppAccess::Company ? $groups : $groups->whereIn('id', $project->appGroups()->select('groups.id'));
    }

    /**
     * Who a delivery goes to now: the schedule's people and the members of its groups who still
     * open the deck, once each.
     *
     * @return Collection<int, User>
     */
    public function recipients(DeckSchedule $schedule): Collection
    {
        return $this->users($schedule->project)
            ->where(fn (Builder $query) => $query
                ->whereHas('deckSchedules', fn (Builder $schedules) => $schedules->whereKey($schedule->id))
                ->orWhereHas('groups', fn (Builder $groups) => $groups->whereHas('deckSchedules', fn (Builder $schedules) => $schedules->whereKey($schedule->id))))
            ->orderBy('id')
            ->get();
    }
}
