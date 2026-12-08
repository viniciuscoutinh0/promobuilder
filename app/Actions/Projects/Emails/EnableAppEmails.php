<?php

declare(strict_types=1);

namespace App\Actions\Projects\Emails;

use App\Exceptions\Mail\AppEmailsNotConfigured;
use App\Models\MailSettings;
use App\Models\Project;
use App\Models\User;

/**
 * The owner turns the app's emails on; only while a provider is in use (ADR 0012).
 */
final readonly class EnableAppEmails
{
    /**
     * @throws AppEmailsNotConfigured
     */
    public function handle(Project $project, User $by): void
    {
        if (MailSettings::current()->mail_provider_id === null) {
            throw AppEmailsNotConfigured::noProvider();
        }

        if ($project->emailsEnabled()) {
            return;
        }

        $project->update(['emails_enabled_at' => now(), 'emails_enabled_by' => $by->id]);
    }
}
