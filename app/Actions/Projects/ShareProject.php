<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Enums\ProjectRole;
use App\Exceptions\Projects\InvalidProjectMember;
use App\Mail\ProjectShared;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Gives a person a role in the project, or changes the role they already have.
 */
final readonly class ShareProject
{
    public function handle(Project $project, User $user, ProjectRole $role, User $sharedBy): ProjectMember
    {
        if ($project->owner_id === $user->id) {
            throw InvalidProjectMember::owner();
        }

        if (! in_array($role, ProjectRole::shareable(), true)) {
            throw InvalidProjectMember::role($role);
        }

        $member = $project->members()->updateOrCreate(['user_id' => $user->id], ['role' => $role]);

        // Only a new member hears about it: a changed role is the owner's own business.
        if ($member->wasRecentlyCreated) {
            Mail::to($user)->queue(new ProjectShared($project, $role, $sharedBy));
        }

        return $member;
    }
}
