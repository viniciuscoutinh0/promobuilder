<?php

declare(strict_types=1);

use App\Actions\Projects\Emails\DisableAppEmails;
use App\Models\Project;

it('turns the emails off', function (): void {
    $project = Project::factory()->create(['emails_enabled_at' => now(), 'emails_enabled_by' => 1]);

    app(DisableAppEmails::class)->handle($project);

    expect($project->refresh())->emailsEnabled()->toBeFalse()->emails_enabled_by->toBeNull();
});
