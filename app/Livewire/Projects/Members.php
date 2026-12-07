<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Projects\CancelProjectInvitation;
use App\Actions\Projects\ChangeInvitationRole;
use App\Actions\Projects\InviteToProject;
use App\Actions\Projects\ShareProject;
use App\Actions\Projects\StopSharingProject;
use App\Enums\ProjectRole;
use App\Exceptions\Projects\InvalidProjectInvitation;
use App\Exceptions\Projects\InvalidProjectMember;
use App\Livewire\Concerns\AuthorizesProject;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectMember;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Compartilhar" of a project: everyone with access sees who else has it; only the owner changes it.
 */
final class Members extends Component
{
    use AuthorizesProject;

    public const string ONLY_OWNER = 'Só o dono do projeto escolhe com quem compartilhar.';

    #[Locked]
    public Project $project;

    public ?int $userId = null;

    public string $role = 'editor';

    public string $inviteEmail = '';

    public string $inviteRole = 'editor';

    /**
     * The people picker (every user) loads only after the modal was opened once.
     */
    public bool $opened = false;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project->loadMissing('owner:id,name,email');
    }

    #[Computed]
    public function canManage(): bool
    {
        return Auth::user()->can('manageMembers', $this->project);
    }

    /**
     * @return Collection<int, ProjectMember>
     */
    #[Computed]
    public function members(): Collection
    {
        return $this->project->members()
            ->with('user:id,name,email')
            ->get()
            ->sortBy(fn (ProjectMember $member): string => mb_strtolower($member->user->name))
            ->values();
    }

    /**
     * Emails the project was shared with that never signed in (ADR 0011).
     *
     * @return Collection<int, ProjectInvitation>
     */
    #[Computed]
    public function invitations(): Collection
    {
        return $this->project->invitations()->orderBy('email')->get();
    }

    /**
     * People the project can still be shared with.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function candidates(): Collection
    {
        if (! $this->opened || ! $this->canManage) {
            return new Collection;
        }

        return User::query()
            ->whereKeyNot($this->project->owner_id)
            ->whereNotIn('id', $this->project->members()->select('user_id'))
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'email']);
    }

    public function open(): void
    {
        $this->project->refresh();
        $this->reset('userId', 'role', 'inviteEmail', 'inviteRole');
        $this->resetValidation();
        $this->opened = true;
        unset($this->members, $this->candidates, $this->invitations);
        Flux::modal('project-members')->show();
    }

    public function share(ShareProject $share): void
    {
        if (! $this->allowed('manageMembers', self::ONLY_OWNER)) {
            return;
        }

        $this->validate([
            'userId' => ['required', 'integer', Rule::exists('users', 'id'), Rule::notIn([$this->project->owner_id])],
            'role' => ['required', Rule::in(array_map(fn (ProjectRole $role): string => $role->value, ProjectRole::shareable()))],
        ], [
            'userId.required' => 'Escolha uma pessoa.',
            'userId.not_in' => 'O dono já tem o projeto.',
        ]);

        $user = User::query()->findOrFail($this->userId);
        $share->handle($this->project, $user, ProjectRole::from($this->role), Auth::user());

        $this->reset('userId', 'role');
        unset($this->members, $this->candidates);
        Flux::toast("Projeto compartilhado com {$user->name}.");
    }

    public function invite(InviteToProject $invite): void
    {
        if (! $this->allowed('manageMembers', self::ONLY_OWNER)) {
            return;
        }

        $this->validate([
            'inviteEmail' => ['required', 'email', 'max:255'],
            'inviteRole' => ['required', Rule::in(array_map(fn (ProjectRole $role): string => $role->value, ProjectRole::shareable()))],
        ], [
            'inviteEmail.required' => 'Digite o e-mail.',
            'inviteEmail.email' => 'Digite um e-mail válido.',
        ]);

        try {
            $result = $invite->handle($this->project, $this->inviteEmail, ProjectRole::from($this->inviteRole), Auth::user());
        } catch (InvalidProjectInvitation|InvalidProjectMember $exception) {
            $this->addError('inviteEmail', $exception instanceof InvalidProjectInvitation ? $exception->getMessage() : 'O dono já tem o projeto.');

            return;
        }

        $this->reset('inviteEmail', 'inviteRole');
        unset($this->members, $this->candidates, $this->invitations);
        Flux::toast($result instanceof ProjectMember
            ? "Projeto compartilhado com {$result->loadMissing('user')->user->name}."
            : "Convite enviado para {$result->email}.");
    }

    public function changeInvitationRole(int $invitationId, string $role, ChangeInvitationRole $change): void
    {
        $newRole = ProjectRole::tryFrom($role);

        if (! $this->allowed('manageMembers', self::ONLY_OWNER) || $newRole === null || ! in_array($newRole, ProjectRole::shareable(), true)) {
            return;
        }

        $invitation = $this->project->invitations()->findOrFail($invitationId);
        $change->handle($invitation, $newRole);

        unset($this->invitations);
        Flux::toast("{$invitation->email} vai entrar como {$newRole->label()}.");
    }

    public function resendInvitation(int $invitationId, InviteToProject $invite): void
    {
        if (! $this->allowed('manageMembers', self::ONLY_OWNER)) {
            return;
        }

        $invitation = $this->project->invitations()->findOrFail($invitationId);
        $invite->handle($this->project, $invitation->email, $invitation->role, Auth::user());

        Flux::toast("Convite reenviado para {$invitation->email}.");
    }

    public function cancelInvitation(int $invitationId, CancelProjectInvitation $cancel): void
    {
        if (! $this->allowed('manageMembers', self::ONLY_OWNER)) {
            return;
        }

        $invitation = $this->project->invitations()->findOrFail($invitationId);
        $cancel->handle($invitation);

        unset($this->invitations);
        Flux::toast("Convite para {$invitation->email} cancelado.");
    }

    public function changeRole(int $memberId, string $role, ShareProject $share): void
    {
        if (! $this->allowed('manageMembers', self::ONLY_OWNER)) {
            return;
        }

        $member = $this->project->members()->with('user')->findOrFail($memberId);
        $newRole = ProjectRole::tryFrom($role);

        if ($newRole === null || ! in_array($newRole, ProjectRole::shareable(), true)) {
            return;
        }

        $share->handle($this->project, $member->user, $newRole, Auth::user());

        unset($this->members);
        Flux::toast("{$member->user->name} agora é {$newRole->label()}.");
    }

    public function remove(int $memberId, StopSharingProject $stopSharing): void
    {
        if (! $this->allowed('manageMembers', self::ONLY_OWNER)) {
            return;
        }

        $member = $this->project->members()->with('user')->findOrFail($memberId);
        $stopSharing->handle($this->project, $member->user);

        unset($this->members, $this->candidates);
        Flux::toast("{$member->user->name} não tem mais acesso ao projeto.");
    }

    public function render(): View
    {
        return view('livewire.projects.members', ['roles' => ProjectRole::shareable()]);
    }
}
