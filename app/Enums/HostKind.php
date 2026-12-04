<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Project;
use App\Models\Version;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The two kinds of host where a project's build runs outside the platform: its preview
 * ({public_id}.{preview_domain}) and its published app ({slug}.{apps_domain}). Each has its own
 * session cookie, and a code or session of one kind never opens the other.
 */
enum HostKind: string
{
    case Preview = 'preview';
    case App = 'app';

    /**
     * Name of the host's subdomain parameter in routes/preview.php and routes/apps.php.
     */
    public function routeParameter(): string
    {
        return match ($this) {
            self::Preview => 'publicId',
            self::App => 'slug',
        };
    }

    /**
     * Prefix of the host's route names (preview.auth, apps.check...).
     */
    public function routeName(): string
    {
        return match ($this) {
            self::Preview => 'preview',
            self::App => 'apps',
        };
    }

    public function findProject(string $subdomain): ?Project
    {
        return Project::query()->where($this->projectColumn(), $subdomain)->first();
    }

    /**
     * Ability of ProjectPolicy a session of this host needs, on every request.
     */
    public function ability(): string
    {
        return match ($this) {
            self::Preview => 'view',
            self::App => 'openApp',
        };
    }

    /**
     * The version whose build this host serves: the newest built one on the preview, the published
     * one on the app.
     *
     * @return HasOne<Version, Project>|BelongsTo<Version, Project>
     */
    public function servedVersion(Project $project): HasOne|BelongsTo
    {
        return match ($this) {
            self::Preview => $project->latestBuiltVersion(),
            self::App => $project->publishedVersion(),
        };
    }

    public function cookieBaseName(): string
    {
        return match ($this) {
            self::Preview => 'pb_preview',
            self::App => 'pb_app',
        };
    }

    /**
     * Same scheme and port as APP_URL, in the form of a browser's Origin / MessageEvent.origin:
     * default ports are dropped.
     */
    public function origin(Project $project): string
    {
        $appUrl = (string) config('app.url');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'http';
        $port = parse_url($appUrl, PHP_URL_PORT);
        $isDefaultPort = $port === null || ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80);

        return "{$scheme}://{$project->{$this->projectColumn()}}.{$this->domain()}".($isDefaultPort ? '' : ":{$port}");
    }

    /**
     * Address on the host that turns a one-time code into the host's session cookie.
     */
    public function entryUrl(Project $project, string $code): string
    {
        return $this->origin($project).route("{$this->routeName()}.auth", [
            $this->routeParameter() => $project->{$this->projectColumn()},
            'code' => $code,
        ], absolute: false);
    }

    private function projectColumn(): string
    {
        return match ($this) {
            self::Preview => 'public_id',
            self::App => 'slug',
        };
    }

    private function domain(): string
    {
        return (string) match ($this) {
            self::Preview => config('promobuilder.preview_domain'),
            self::App => config('promobuilder.apps_domain'),
        };
    }
}
