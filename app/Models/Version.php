<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\Apps\AppManifestData;
use App\Data\Emails\EmailTemplateData;
use App\Data\Routines\RoutineData;
use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
use App\Enums\VersionSource;
use Database\Factories\VersionFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Version extends Model
{
    /** @use HasFactory<VersionFactory> */
    use HasFactory;

    /** The latest built versions the publish dialog offers: their published builds are kept. */
    public const int PUBLISHABLE_COUNT = 50;

    /**
     * Also a deleted project: its history and the reports still name it.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Versions whose build succeeded: the ones the preview can serve and production can publish.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function built(Builder $query): void
    {
        $query->where('build_status', BuildStatus::Succeeded->value);
    }

    /**
     * Later versions of the same project, built or not.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function newerThan(Builder $query, self $version): void
    {
        $query->where('project_id', $version->project_id)->where('number', '>', $version->number);
    }

    /**
     * A template the build froze in this version, or null (ADR 0012).
     */
    public function emailTemplate(string $name): ?EmailTemplateData
    {
        $stored = $this->email_templates[$name] ?? null;

        return is_array($stored) ? EmailTemplateData::fromStored($name, $stored) : null;
    }

    public function routine(string $name): ?RoutineData
    {
        $stored = $this->routines[$name] ?? null;

        return is_array($stored) ? RoutineData::fromStored($name, $stored) : null;
    }

    /**
     * @return array<string, RoutineData> by name
     */
    public function routines(): array
    {
        $routines = [];
        foreach ($this->routines ?? [] as $name => $stored) {
            $routines[(string) $name] = RoutineData::fromStored((string) $name, $stored);
        }

        return $routines;
    }

    /**
     * The app.config.json the build froze in this version.
     */
    public function manifest(): AppManifestData
    {
        /** @var array<string, mixed>|null $config */
        $config = $this->app_config;

        return AppManifestData::fromArray($config);
    }

    /**
     * Every template the build froze in this version, by name.
     *
     * @return array<string, EmailTemplateData>
     */
    public function emailTemplates(): array
    {
        $templates = [];
        foreach ($this->email_templates ?? [] as $name => $stored) {
            $templates[(string) $name] = EmailTemplateData::fromStored((string) $name, $stored);
        }

        return $templates;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'int',
            'autofix_attempt' => 'int',
            'source' => VersionSource::class,
            'build_status' => BuildStatus::class,
            'build_failure' => BuildFailure::class,
            'built_at' => 'datetime',
            'app_config' => 'array',
            'app_migrations' => 'array',
            'email_templates' => 'array',
            'routines' => 'array',
        ];
    }
}
