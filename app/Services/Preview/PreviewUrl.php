<?php

declare(strict_types=1);

namespace App\Services\Preview;

use App\Models\Project;

/**
 * URLs on the preview host ({public_id}.{preview_domain}), same scheme and port as APP_URL.
 */
final readonly class PreviewUrl
{
    public function base(Project $project): string
    {
        $appUrl = (string) config('app.url');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'http';
        $port = parse_url($appUrl, PHP_URL_PORT);

        return "{$scheme}://{$project->public_id}.".config('promobuilder.preview_domain').($port ? ":{$port}" : '');
    }

    public function entry(Project $project, string $code): string
    {
        return $this->base($project).'/__pb/auth?code='.urlencode($code);
    }
}
