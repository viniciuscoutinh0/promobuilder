<?php

declare(strict_types=1);

use App\Enums\ProjectRole;
use App\Livewire\Projects\Members;
use App\Mail\ProjectShared;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

it('lets the owner share the project with a person picked from everyone else', function (): void {
    $project = Project::factory()->create();
    $person = User::factory()->create(['name' => 'Ana Souza']);

    Livewire::actingAs($project->owner)->test(Members::class, ['project' => $project])
        ->call('open')
        ->assertSee('Ana Souza')
        ->set('userId', $person->id)
        ->set('role', ProjectRole::Viewer->value)
        ->call('share')
        ->assertHasNoErrors()
        ->assertSee('Visualizador');

    expect($person->can('view', $project))->toBeTrue()
        ->and($person->can('update', $project))->toBeFalse();
});

it('asks for a person and refuses the owner', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Members::class, ['project' => $project])
        ->call('share')
        ->assertHasErrors(['userId' => 'required'])
        ->set('userId', $project->owner_id)
        ->call('share')
        ->assertHasErrors(['userId' => 'not_in']);
});

it('lets the owner change a role and remove a person', function (): void {
    $project = Project::factory()->create();
    $member = ProjectMember::factory()->for($project)->create();

    $component = Livewire::actingAs($project->owner)->test(Members::class, ['project' => $project])
        ->call('changeRole', $member->id, ProjectRole::Viewer->value);

    expect($member->user->can('update', $project))->toBeFalse();

    $component->call('remove', $member->id);

    expect($member->user->can('view', $project))->toBeFalse();
});

it('shows members who has the project but keeps the choice with the owner', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $other = ProjectMember::factory()->viewer()->for($project)->create();
    $outsider = User::factory()->create();

    Livewire::actingAs($editor)->test(Members::class, ['project' => $project])
        ->call('open')
        ->assertSee([$project->owner->name, $other->user->name])
        ->assertDontSee($outsider->name)
        ->set('userId', $outsider->id)
        ->call('share')
        ->call('remove', $other->id);

    expect($outsider->can('view', $project))->toBeFalse()
        ->and($other->user->can('view', $project))->toBeTrue();
});

it('lets the owner invite a company email, listed as a pending invitation', function (): void {
    Mail::fake();
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Members::class, ['project' => $project])
        ->call('open')
        ->set('inviteEmail', 'bia@promofarma.com.br')
        ->set('inviteRole', ProjectRole::Viewer->value)
        ->call('invite')
        ->assertHasNoErrors()
        ->assertSet('inviteEmail', '')
        ->assertSee('bia@promofarma.com.br')
        ->assertSee('Convite pendente');

    expect($project->invitations()->sole()->role)->toBe(ProjectRole::Viewer);
    Mail::assertQueued(ProjectShared::class, 1);
});

it('refuses an email outside the company and asks for one', function (): void {
    Mail::fake();
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Members::class, ['project' => $project])
        ->call('invite')
        ->assertHasErrors(['inviteEmail' => 'required'])
        ->set('inviteEmail', 'bia@gmail.com')
        ->call('invite')
        ->assertHasErrors('inviteEmail')
        ->assertSee('Só e-mails da empresa (promofarma.com.br).');

    expect(ProjectInvitation::query()->exists())->toBeFalse();
});

it('lets the owner change the role of an invitation, send it again and cancel it', function (): void {
    Mail::fake();
    $project = Project::factory()->create();
    $invitation = ProjectInvitation::factory()->for($project)->create();

    $component = Livewire::actingAs($project->owner)->test(Members::class, ['project' => $project])
        ->call('changeInvitationRole', $invitation->id, ProjectRole::Viewer->value)
        ->call('resendInvitation', $invitation->id);

    expect($invitation->refresh()->role)->toBe(ProjectRole::Viewer);
    Mail::assertQueued(ProjectShared::class, fn (ProjectShared $mail): bool => $mail->hasTo($invitation->email) && $mail->role === ProjectRole::Viewer && $mail->invitation);

    $component->call('cancelInvitation', $invitation->id);

    expect(ProjectInvitation::query()->exists())->toBeFalse();
});

it('keeps invitations with the owner: a member sees them but cannot invite, resend or cancel', function (): void {
    Mail::fake();
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $invitation = ProjectInvitation::factory()->for($project)->create();

    Livewire::actingAs($editor)->test(Members::class, ['project' => $project])
        ->call('open')
        ->assertSee($invitation->email)
        ->set('inviteEmail', 'caio@promofarma.com.br')
        ->call('invite')
        ->call('resendInvitation', $invitation->id)
        ->call('changeInvitationRole', $invitation->id, ProjectRole::Viewer->value)
        ->call('cancelInvitation', $invitation->id);

    expect($project->invitations()->pluck('email')->all())->toBe([$invitation->email])
        ->and($invitation->refresh()->role)->toBe(ProjectRole::Editor);
    Mail::assertNothingQueued();
});

it('does not reach the invitations of another project', function (): void {
    $project = Project::factory()->create();
    $foreign = ProjectInvitation::factory()->create();

    Livewire::actingAs($project->owner)->test(Members::class, ['project' => $project])
        ->call('cancelInvitation', $foreign->id)
        ->assertNotFound();

    expect($foreign->fresh())->not->toBeNull();
});
