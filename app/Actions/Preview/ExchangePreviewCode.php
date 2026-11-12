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
        $key = IssuePreviewCode::key($code);

        // Cache::pull is get + forget: the lock makes consuming the one-time code atomic.
        /** @var array{project_id: int, user_id: int}|null|false $grant */
        $grant = Cache::lock($key.':lock', 10)->get(fn (): mixed => Cache::pull($key));

        if ($grant === false) {
            throw PreviewAccessDenied::invalidCode();
        }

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
