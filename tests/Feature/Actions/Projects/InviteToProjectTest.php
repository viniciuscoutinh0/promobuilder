<?php

declare(strict_types=1);

use App\Actions\Projects\InviteToProject;
use App\Enums\ProjectRole;
use App\Exceptions\Projects\InvalidProjectInvitation;
use App\Exceptions\Projects\InvalidProjectMember;
use App\Mail\ProjectShared;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

it('invites a company email that never signed in and emails the invitation', function (): void {
    Mail::fake();
    $project = Project::factory()->create();

    app(InviteToProject::class)->handle($project, '  Bia.Lima@Promofarma.com.br ', ProjectRole::Viewer, $project->owner);

    $invitation = $project->invitations()->sole();
    expect($invitation->email)->toBe('bia.lima@promofarma.com.br')
        ->and($invitation->role)->toBe(ProjectRole::Viewer)
        ->and($invitation->invited_by)->toBe($project->owner_id)
        ->and($project->members()->exists())->toBeFalse();
    Mail::assertQueued(ProjectShared::class, fn (ProjectShared $mail): bool => $mail->hasTo('bia.lima@promofarma.com.br') && $mail->invitation);
});

it('shares straight away with someone who already signed in, whatever the case of their email', function (): void {
    Mail::fake();
    $project = Project::factory()->create();
    $ana = User::factory()->create(['email' => 'ana@promofarma.com.br']);

    app(InviteToProject::class)->handle($project, 'ANA@promofarma.com.br', ProjectRole::Editor, $project->owner);

    expect($ana->can('update', $project))->toBeTrue()
        ->and(ProjectInvitation::query()->exists())->toBeFalse();
    Mail::assertQueued(ProjectShared::class, fn (ProjectShared $mail): bool => $mail->hasTo($ana->email) && ! $mail->invitation);
});

it('changes the role of a pending invitation and sends it again when the same email is invited', function (): void {
    Mail::fake();
    $project = Project::factory()->create();

    app(InviteToProject::class)->handle($project, 'bia@promofarma.com.br', ProjectRole::Viewer, $project->owner);
    app(InviteToProject::class)->handle($project, 'bia@promofarma.com.br', ProjectRole::Editor, $project->owner);

    expect($project->invitations()->sole()->role)->toBe(ProjectRole::Editor);
    Mail::assertQueued(ProjectShared::class, 2);
});

it('refuses an email outside the company domains, and the owner role', function (): void {
    Mail::fake();
    config(['promobuilder.invite_domains' => ['promofarma.com.br', 'nakano.com.br']]);
    $project = Project::factory()->create();

    expect(fn () => app(InviteToProject::class)->handle($project, 'bia@gmail.com', ProjectRole::Viewer, $project->owner))
        ->toThrow(InvalidProjectInvitation::class, 'Só e-mails da empresa (promofarma.com.br, nakano.com.br).')
        ->and(fn () => app(InviteToProject::class)->handle($project, 'bia@promofarma.com.br.evil.com', ProjectRole::Viewer, $project->owner))
        ->toThrow(InvalidProjectInvitation::class)
        ->and(fn () => app(InviteToProject::class)->handle($project, 'promofarma.com.br', ProjectRole::Viewer, $project->owner))
        ->toThrow(InvalidProjectInvitation::class)
        ->and(fn () => app(InviteToProject::class)->handle($project, 'a@b@promofarma.com.br', ProjectRole::Viewer, $project->owner))
        ->toThrow(InvalidProjectInvitation::class)
        ->and(fn () => app(InviteToProject::class)->handle($project, 'bia@promofarma.com.br', ProjectRole::Owner, $project->owner))
        ->toThrow(InvalidProjectMember::class)
        ->and(ProjectInvitation::query()->exists())->toBeFalse();
    Mail::assertNothingQueued();
});

it('drops a pending invitation once its email belongs to someone the project is shared with', function (): void {
    Mail::fake();
    $project = Project::factory()->create();
    ProjectInvitation::factory()->for($project)->create(['email' => 'ana@promofarma.com.br']);
    $ana = User::factory()->create(['email' => 'ana@promofarma.com.br']);

    app(InviteToProject::class)->handle($project, 'ana@promofarma.com.br', ProjectRole::Viewer, $project->owner);

    expect($ana->can('view', $project))->toBeTrue()
        ->and($project->invitations()->exists())->toBeFalse();
});

it('tells the owner they already have the project when they invite their own email', function (): void {
    $owner = User::factory()->create(['email' => 'dono@promofarma.com.br']);
    $project = Project::factory()->for($owner, 'owner')->create();

    app(InviteToProject::class)->handle($project, 'Dono@promofarma.com.br', ProjectRole::Editor, $owner);
})->throws(InvalidProjectInvitation::class, 'O dono já tem o projeto.');
