<?php

declare(strict_types=1);

namespace App\Queries\Chat;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Message;
use App\Models\Project;

/**
 * The agent's latest round of questions that nobody answered yet: no message was written after it.
 */
final readonly class OpenQuestionRoundQuery
{
    public function handle(Project $project): ?Message
    {
        $latest = $project->messages()->latest('id')->first();

        return $latest !== null && $latest->role === MessageRole::Assistant && $latest->questions !== null
            && $latest->status === MessageStatus::Completed
            ? $latest
            : null;
    }
}
