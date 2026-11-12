<?php

declare(strict_types=1);

namespace App\Actions\Preview;

use App\Exceptions\Preview\PreviewAccessDenied;
use App\Models\Project;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Turns a one-time code into a preview session token for that project only.
 */
final readonly class ExchangePreviewCode
{
    public const int SESSION_MINUTES = 720;

    public function handle(Project $project, string $code): string
    {
        /** @var array{project_id: int, user_id: int}|null $grant */
        $grant = Cache::pull(IssuePreviewCode::key($code));

        if ($grant === null || $grant['project_id'] !== $project->id) {
            throw PreviewAccessDenied::invalidCode();
        }

        $token = Str::random(64);

        Cache::put(self::key($token), $grant, now()->addMinutes(self::SESSION_MINUTES));

        return $token;
    }

    public static function key(string $token): string
    {
        return 'preview:session:'.hash('sha256', $token);
    }
}
