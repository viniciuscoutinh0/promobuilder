<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\AppEnvironment;
use App\Enums\ProjectRole;
use App\Enums\ProjectSection;
use App\Models\Project;
use App\Models\User;
use App\Queries\Apps\AppAudienceQuery;

final class ProjectPolicy
{
    /**
     * A deleted project opens to nobody, not even from a page that was already open. A class name
     * comes instead of a project for create.
     */
    public function before(User $user, string $ability, Project|string $project): ?bool
    {
        return $project instanceof Project && $project->trashed() ? false : null;
    }

    public function create(User $user): bool
    {
        if ($user->is_admin || $user->can_create_projects) {
            return true;
        }

        return $user->groups()->where('can_create_projects', true)->exists();
    }

    public function view(User $user, Project $project): bool
    {
        return $user->is_admin || $this->roleOf($user, $project) instanceof ProjectRole;
    }

    /**
     * Chatting, editing code and restoring versions.
     */
    public function update(User $user, Project $project): bool
    {
        return $this->roleOf($user, $project)?->canEdit() ?? false;
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->isOwner($user, $project);
    }

    /**
     * Choosing the company data the app reads: adding free sources and asking for restricted ones (ADR 0020).
     */
    public function chooseData(User $user, Project $project): bool
    {
        return $this->isOwner($user, $project);
    }

    /**
     * Turning the app's emails on and off: the owner answers for what the app sends (ADR 0012).
     */
    public function manageEmails(User $user, Project $project): bool
    {
        return $project->kind->serves(ProjectSection::Emails) && $this->isOwner($user, $project);
    }

    /**
     * Turning the published app's routines on and off: they run as the owner (ADR 0022).
     */
    public function manageRoutines(User $user, Project $project): bool
    {
        return $project->kind->serves(ProjectSection::Routines) && $this->isOwner($user, $project);
    }

    /**
     * "Executar no preview": a routine on the preview, as whoever runs it, like testing the app.
     */
    public function runRoutines(User $user, Project $project): bool
    {
        return $project->kind->serves(ProjectSection::Routines) && ($this->roleOf($user, $project)?->canEdit() ?? false);
    }

    /**
     * Publishing a version, rolling back and taking the app offline.
     */
    public function publish(User $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    /**
     * Choosing the people the project is shared with, and their roles.
     */
    public function manageMembers(User $user, Project $project): bool
    {
        return $this->isOwner($user, $project);
    }

    /**
     * Choosing who may open the published app.
     */
    public function manageAppAccess(User $user, Project $project): bool
    {
        return $this->isOwner($user, $project);
    }

    /**
     * The deck's schedules (ADR 0017): its owner and editors, like the rest of the deck's work.
     */
    public function manageDeckSchedules(User $user, Project $project): bool
    {
        return $project->kind->serves(ProjectSection::Schedules) && ($this->roleOf($user, $project)?->canEdit() ?? false);
    }

    /**
     * Mais → Análises: the visits of the published project, for the owner, editors and admins.
     */
    public function viewAnalytics(User $user, Project $project): bool
    {
        return $user->is_admin || $this->update($user, $project);
    }

    /**
     * Mais → Papéis: the owner sees and changes who holds the app's roles, without the app's own screen (ADR 0013).
     */
    public function manageAppRoles(User $user, Project $project): bool
    {
        return $project->kind->serves(ProjectSection::Roles) && $this->isOwner($user, $project);
    }

    /**
     * Opening the published app ({slug}.{apps_domain}). Viewers of the project are not included:
     * by default only the owner and editors open it, until the owner chooses more people.
     */
    public function openApp(User $user, Project $project): bool
    {
        return app(AppAudienceQuery::class)->opens($user, $project);
    }

    /**
     * The "Banco" panel: preview data for the people who build the app, production data only for
     * the owner (who answers for it) and admins.
     */
    public function viewAppData(User $user, Project $project, AppEnvironment $environment): bool
    {
        if ($environment === AppEnvironment::Production) {
            return $user->is_admin || $this->isOwner($user, $project);
        }

        return $this->roleOf($user, $project)?->canEdit() ?? false;
    }

    /**
     * Downloading the whole .sqlite file (every user's rows at once).
     */
    public function downloadAppData(User $user, Project $project): bool
    {
        return $user->is_admin || $this->isOwner($user, $project);
    }

    /**
     * Rows changed by hand in the "Banco" panel: preview by the people who build the app, production
     * only by the owner (and audited).
     */
    public function editAppData(User $user, Project $project, AppEnvironment $environment): bool
    {
        if ($environment === AppEnvironment::Production) {
            return $this->isOwner($user, $project);
        }

        return $this->roleOf($user, $project)?->canEdit() ?? false;
    }

    /**
     * Putting a nightly snapshot back in production.
     */
    public function restoreAppData(User $user, Project $project): bool
    {
        return $this->isOwner($user, $project);
    }

    /**
     * Raising the size cap of the production database.
     */
    public function limitAppData(User $user, Project $project): bool
    {
        return $user->is_admin;
    }

    public function resetPreviewData(User $user, Project $project): bool
    {
        return $this->isOwner($user, $project);
    }

    private function isOwner(User $user, Project $project): bool
    {
        return $project->owner_id === $user->id;
    }

    private function roleOf(User $user, Project $project): ?ProjectRole
    {
        if ($this->isOwner($user, $project)) {
            return ProjectRole::Owner;
        }

        return $project->members()->where('user_id', $user->id)->first(['role'])?->role;
    }
}
