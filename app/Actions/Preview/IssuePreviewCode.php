<?php

declare(strict_types=1);

namespace App\Actions\Preview;

use App\Exceptions\Preview\PreviewAccessDenied;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * One-time code that carries the platform login over to the preview host (another origin).
 */
final readonly class IssuePreviewCode
{
    public const int TTL_SECONDS = 60;

    public function handle(Project $project, User $user): string
    {
        if (! $user->can('view', $project)) {
            throw PreviewAccessDenied::notAllowed();
        }

        $code = Str::random(48);

        Cache::put(self::key($code), ['project_id' => $project->id, 'user_id' => $user->id], self::TTL_SECONDS);

        return $code;
    }

    public static function key(string $code): string
    {
        return 'preview:code:'.hash('sha256', $code);
    }
}
