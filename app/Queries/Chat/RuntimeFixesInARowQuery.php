<?php

declare(strict_types=1);

namespace App\Queries\Chat;

use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Models\Project;

/**
 * How many runtime fixes ("Corrigir" on a preview error) the project's latest requests are, in a
 * row. Any other request of a person or of the build auto-fix ends the series.
 */
final readonly class RuntimeFixesInARowQuery
{
    private const int LOOK_BACK = 10;

    public function handle(Project $project): int
    {
        $kinds = $project->messages()
            ->where('role', MessageRole::User->value)
            ->latest('id')
            ->limit(self::LOOK_BACK)
            ->pluck('kind');

        $count = 0;
        foreach ($kinds as $kind) {
            if ($kind !== MessageKind::RuntimeFix) {
                break;
            }
            $count++;
        }

        return $count;
    }
}
