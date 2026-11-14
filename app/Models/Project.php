<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppAccess;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<ProjectMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @return HasMany<ProjectDataGrant, $this>
     */
    public function dataGrants(): HasMany
    {
        return $this->hasMany(ProjectDataGrant::class);
    }

    /**
     * @return HasMany<Version, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(Version::class);
    }

    /**
     * @return BelongsTo<Version, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(Version::class, 'current_version_id');
    }

    /**
     * Version served at {slug}.{apps_domain}; null while the app is not published.
     *
     * @return BelongsTo<Version, $this>
     */
    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(Version::class, 'published_version_id');
    }

    /**
     * @return HasMany<Deployment, $this>
     */
    public function deployments(): HasMany
    {
        return $this->hasMany(Deployment::class);
    }

    /**
     * Users chosen by the owner to open the published app (restricted access).
     *
     * @return BelongsToMany<User, $this>
     */
    public function appUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_app_users')->withTimestamps();
    }

    /**
     * @return BelongsToMany<Group, $this>
     */
    public function appGroups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'project_app_groups')->withTimestamps();
    }

    /**
     * @return HasMany<AppDataAudit, $this>
     */
    public function appDataAudits(): HasMany
    {
        return $this->hasMany(AppDataAudit::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'app_access' => AppAccess::class,
            'app_db_max_mb' => 'int',
        ];
    }
}
