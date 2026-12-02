<?php

declare(strict_types=1);

namespace App\Queries\Skills;

use App\Enums\MessageRole;
use App\Models\Message;
use App\Models\Version;

/**
 * The catalog skills tagged on the request whose answer committed a version, so a fix of that
 * version follows them too (ADR 0008). The request is the person's message right before the answer.
 */
final readonly class VersionRequestSkillsQuery
{
    /**
     * @return list<int>
     */
    public function handle(Version $version): array
    {
        if ($version->message_id === null) {
            return [];
        }

        $skills = Message::query()
            ->where('project_id', $version->project_id)
            ->where('role', MessageRole::User->value)
            ->where('id', '<', $version->message_id)
            ->latest('id')
            ->value('skills');

        $skills = is_string($skills) ? json_decode($skills, true) : $skills;

        return is_array($skills) ? array_values(array_map(intval(...), $skills)) : [];
    }
}
