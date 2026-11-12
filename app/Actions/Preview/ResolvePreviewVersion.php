<?php

declare(strict_types=1);

namespace App\Actions\Preview;

use App\Enums\BuildStatus;
use App\Exceptions\Preview\PreviewAccessDenied;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Checks a preview session on every request and picks the build to serve.
 */
final readonly class ResolvePreviewVersion
{
    /**
     * @return int|null The newest successfully built version number, or null when none exists yet.
     */
    public function handle(Project $project, string $token): ?int
    {
        /** @var array{project_id: int, user_id: int}|null $grant */
        $grant = Cache::get(ExchangePreviewCode::key($token));

        if ($grant === null || $grant['project_id'] !== $project->id) {
            throw PreviewAccessDenied::invalidToken();
        }

        $user = User::query()->find($grant['user_id']);

        if ($user === null || ! $user->can('view', $project)) {
            throw PreviewAccessDenied::notAllowed();
        }

        $number = $project->versions()
            ->where('build_status', BuildStatus::Succeeded->value)
            ->max('number');

        return $number === null ? null : (int) $number;
    }
}
