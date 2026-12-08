<?php

declare(strict_types=1);

use App\Actions\Projects\Emails\EnableAppEmails;
use App\Exceptions\Mail\AppEmailsNotConfigured;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\Project;

it('turns the emails on and records who did it', function (): void {
    MailSettings::current()->update(['mail_provider_id' => MailProvider::factory()->tested()->create()->id]);
    $project = Project::factory()->create();

    app(EnableAppEmails::class)->handle($project, $project->owner);

    expect($project->refresh())
        ->emailsEnabled()->toBeTrue()
        ->emails_enabled_by->toBe($project->owner->id);
});

it('keeps the first date when turned on twice', function (): void {
    MailSettings::current()->update(['mail_provider_id' => MailProvider::factory()->tested()->create()->id]);
    $project = Project::factory()->create(['emails_enabled_at' => now()->subDay()]);

    app(EnableAppEmails::class)->handle($project, $project->owner);

    expect($project->refresh()->emails_enabled_at->isYesterday())->toBeTrue();
});

it('refuses while no provider is in use', function (): void {
    $project = Project::factory()->create();

    expect(fn () => app(EnableAppEmails::class)->handle($project, $project->owner))->toThrow(AppEmailsNotConfigured::class);

    expect($project->refresh()->emailsEnabled())->toBeFalse();
});
