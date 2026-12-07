<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Enums\ProjectRole;
use App\Exceptions\Projects\InvalidProjectInvitation;
use App\Exceptions\Projects\InvalidProjectMember;
use App\Mail\ProjectShared;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Shares a project by email (ADR 0011): with the person, when they already signed in, or as an
 * invitation that becomes a membership at their first login. Only company emails: the login is
 * single tenant, so anyone else could never accept.
 */
final readonly class InviteToProject
{
    public function __construct(private ShareProject $share) {}

    /**
     * @throws InvalidProjectInvitation When the email is outside the company domains, or is the owner's.
     * @throws InvalidProjectMember When the role is not one a project is shared as.
     */
    public function handle(Project $project, string $email, ProjectRole $role, User $invitedBy): ProjectMember|ProjectInvitation
    {
        $email = mb_strtolower(trim($email));
        $domains = config('promobuilder.invite_domains');

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || ! in_array(Str::afterLast($email, '@'), $domains, true)) {
            throw InvalidProjectInvitation::domain($domains);
        }

        if (! $role->isShareable()) {
            throw InvalidProjectMember::role($role);
        }

        $user = User::query()->withEmail($email)->first();

        if ($user?->id === $project->owner_id) {
            throw InvalidProjectInvitation::owner();
        }

        if ($user !== null) {
            return DB::transaction(function () use ($project, $user, $role, $invitedBy, $email): ProjectMember {
                $project->invitations()->where('email', $email)->delete();

                return $this->share->handle($project, $user, $role, $invitedBy);
            });
        }

        $invitation = $project->invitations()->updateOrCreate(['email' => $email], ['role' => $role, 'invited_by' => $invitedBy->id]);
        Mail::to($email)->queue(new ProjectShared($project, $role, $invitedBy, invitation: true));

        return $invitation;
    }
}
