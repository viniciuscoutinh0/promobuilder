<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Project;
use App\Models\Version;
use App\Services\Builder\BuilderContract;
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

    public function routeParameter(): string
    {
        return match ($this) {
            self::Preview => 'publicId',
            self::App => 'slug',
        };
    }

    /**
     * Regex of the host's subdomain, without anchors: the route constraint, which nginx's
     * server_name repeats (.docker/nginx/default.conf). A slug is a DNS label.
     */
    public function subdomainPattern(): string
    {
        return match ($this) {
            self::Preview => BuilderContract::publicIdPattern(),
            self::App => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?',
        };
    }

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
     * Whether the host lets in visitors without a session: only a published app open to anyone
     * (ADR 0024), never a preview.
     */
    public function opensAnonymously(Project $project): bool
    {
        return $this === self::App && $project->app_access === AppAccess::Public;
    }

    public function ability(): string
    {
        return match ($this) {
            self::Preview => 'view',
            self::App => 'openApp',
        };
    }

    /**
     * The app database the host's gateway reads and writes.
     */
    public function environment(): AppEnvironment
    {
        return match ($this) {
            self::Preview => AppEnvironment::Preview,
            self::App => AppEnvironment::Production,
        };
    }

    /**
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
