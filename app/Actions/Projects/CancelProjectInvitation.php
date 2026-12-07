<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Models\ProjectInvitation;

/**
 * The invited email no longer gets the project at its first login; the email already sent stays sent.
 */
final readonly class CancelProjectInvitation
{
    public function handle(ProjectInvitation $invitation): void
    {
        $invitation->delete();
    }
}
