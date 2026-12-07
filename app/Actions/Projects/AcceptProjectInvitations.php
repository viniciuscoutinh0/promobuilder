<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Models\ProjectInvitation;
use App\Models\ProjectMember;
use App\Models\User;

/**
 * The projects shared with the person's email before they ever signed in become theirs (ADR 0011).
 * Someone already a member keeps their role.
 */
final readonly class AcceptProjectInvitations
{
    public function handle(User $user): void
    {
        ProjectInvitation::query()->withEmail($user->email)->get()->each(function (ProjectInvitation $invitation) use ($user): void {
            ProjectMember::query()->firstOrCreate(
                ['project_id' => $invitation->project_id, 'user_id' => $user->id],
                ['role' => $invitation->role],
            );
            $invitation->delete();
        });
    }
}
