<?php

declare(strict_types=1);

namespace App\Actions\Projects\Emails;

use App\Models\Project;

/**
 * The app stops sending; emails already queued are canceled when their job runs (ADR 0012).
 */
final readonly class DisableAppEmails
{
    public function handle(Project $project): void
    {
        $project->update(['emails_enabled_at' => null, 'emails_enabled_by' => null]);
    }
}
