<?php

declare(strict_types=1);

use App\Actions\Projects\ShareProject;
use App\Enums\ProjectRole;
use App\Exceptions\Projects\InvalidProjectMember;
use App\Mail\ProjectShared;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

it('shares the project so the person sees and edits it as their role allows', function (): void {
    $project = Project::factory()->create();
    $editor = User::factory()->create();
    $viewer = User::factory()->create();

    app(ShareProject::class)->handle($project, $editor, ProjectRole::Editor, $project->owner);
    app(ShareProject::class)->handle($project, $viewer, ProjectRole::Viewer, $project->owner);

    expect($editor->can('update', $project))->toBeTrue()
        ->and($viewer->can('view', $project))->toBeTrue()
        ->and($viewer->can('update', $project))->toBeFalse();
});

it('changes the role of someone the project is already shared with', function (): void {
    $project = Project::factory()->create();
    $person = User::factory()->create();

    app(ShareProject::class)->handle($project, $person, ProjectRole::Editor, $project->owner);
    app(ShareProject::class)->handle($project, $person, ProjectRole::Viewer, $project->owner);

    expect($project->members()->count())->toBe(1)
        ->and($person->can('update', $project))->toBeFalse();
});

it('never makes the owner a member nor shares the owner role', function (): void {
    $project = Project::factory()->create();

    expect(fn () => app(ShareProject::class)->handle($project, $project->owner, ProjectRole::Viewer, $project->owner))->toThrow(InvalidProjectMember::class)
        ->and(fn () => app(ShareProject::class)->handle($project, User::factory()->create(), ProjectRole::Owner, $project->owner))->toThrow(InvalidProjectMember::class)
        ->and($project->members()->count())->toBe(0);
});

it('emails the person the project is shared with, but not when only their role changes', function (): void {
    Mail::fake();
    $project = Project::factory()->create();
    $person = User::factory()->create();

    app(ShareProject::class)->handle($project, $person, ProjectRole::Editor, $project->owner);
    app(ShareProject::class)->handle($project, $person, ProjectRole::Viewer, $project->owner);

    Mail::assertQueued(ProjectShared::class, 1);
    Mail::assertQueued(ProjectShared::class, fn (ProjectShared $mail): bool => $mail->hasTo($person->email)
        && $mail->project->is($project)
        && $mail->role === ProjectRole::Editor
        && $mail->sharedBy->is($project->owner)
        && ! $mail->invitation);
});
