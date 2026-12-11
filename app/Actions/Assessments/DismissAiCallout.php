<?php

declare(strict_types=1);

namespace App\Actions\Assessments;

use App\Models\User;

final readonly class DismissAiCallout
{
    public function handle(User $user): void
    {
        $user->update(['ai_callout_dismissed_at' => now()]);
    }
}
