<?php

declare(strict_types=1);

namespace App\Services\Publishing;

use App\Models\Project;

/**
 * URLs of a published app ({slug}.{apps_domain}), same scheme and port as APP_URL.
 */
final readonly class AppUrl
{
    public function base(Project $project): string
    {
        $appUrl = (string) config('app.url');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'http';
        $port = parse_url($appUrl, PHP_URL_PORT);
        $isDefaultPort = $port === null || ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80);

        return "{$scheme}://{$project->slug}.".config('promobuilder.apps_domain').($isDefaultPort ? '' : ":{$port}");
    }

    public function entry(Project $project, string $code): string
    {
        return $this->base($project).'/__pb/auth?code='.urlencode($code);
    }

    /**
     * Platform page that signs the user in and sends them back to $path of the app.
     */
    public function signIn(Project $project, string $path): string
    {
        return rtrim((string) config('app.url'), '/').route('apps.open', ['project' => $project->slug, 'path' => $path], absolute: false);
    }
}
