<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Models\User;

/**
 * The person closed the sidebar callout that invites to the AI assessment: it does not come back.
 */
final readonly class DismissAiCallout
{
    public function handle(User $user): void
    {
        $user->update(['ai_callout_dismissed_at' => now()]);
    }
}
