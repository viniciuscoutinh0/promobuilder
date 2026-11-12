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
        return $this->origin($project);
    }

    /**
     * Same form as a browser's Origin / MessageEvent.origin: default ports are dropped.
     */
    public function origin(Project $project): string
    {
        $appUrl = (string) config('app.url');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'http';
        $port = parse_url($appUrl, PHP_URL_PORT);
        $isDefaultPort = $port === null || ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80);

        return "{$scheme}://{$project->public_id}.".config('promobuilder.preview_domain').($isDefaultPort ? '' : ":{$port}");
    }

    public function entry(Project $project, string $code): string
    {
        return $this->base($project).'/__pb/auth?code='.urlencode($code);
    }
}
