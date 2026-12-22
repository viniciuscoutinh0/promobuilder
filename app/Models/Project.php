<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\Routines\RoutineData;
use App\Enums\AppAccess;
use App\Enums\DeckExportFormat;
use App\Enums\ProjectKind;
use App\Enums\ProjectSection;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * First template with vitest and the platform's test and lint rules (docs/design.md, 8f).
     */
    public const int CHECKED_TEMPLATE_VERSION = 2;

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * The people the owner shared the project with (Editor or Viewer); the owner is owner_id, never a member.
     *
     * @return HasMany<ProjectMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /**
     * @return HasMany<ProjectInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(ProjectInvitation::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * The app a deck reads its data from, with each reader's own access (ADR 0025).
     *
     * @return BelongsTo<Project, $this>
     */
    public function sourceApp(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'source_app_id');
    }

    /**
     * Free sources the owner added to this project (ADR 0020).
     *
     * @return HasMany<ProjectDataSource, $this>
     */
    public function dataSources(): HasMany
    {
        return $this->hasMany(ProjectDataSource::class);
    }

    /**
     * Catalog skills turned on in this project (ADR 0008).
     *
     * @return BelongsToMany<AgentSkill, $this>
     */
    public function agentSkills(): BelongsToMany
    {
        return $this->belongsToMany(AgentSkill::class, 'project_agent_skill')->withPivot('activated_by')->withTimestamps();
    }

    /**
     * @return HasMany<ProjectFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(ProjectFile::class);
    }

    /**
     * @return HasMany<Version, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(Version::class);
    }

    /**
     * The build the preview serves: the newest version that built successfully.
     *
     * @return HasOne<Version, $this>
     */
    public function latestBuiltVersion(): HasOne
    {
        return $this->hasOne(Version::class)->ofMany(['number' => 'max'], fn (Builder $query) => $query->built());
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
     * @return HasMany<AppRoleAssignment, $this>
     */
    public function appRoleAssignments(): HasMany
    {
        return $this->hasMany(AppRoleAssignment::class);
    }

    /**
     * @return BelongsToMany<Group, $this>
     */
    public function appGroups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'project_app_groups')->withTimestamps();
    }

    /**
     * @return HasMany<AppRoutine, $this>
     */
    public function appRoutines(): HasMany
    {
        return $this->hasMany(AppRoutine::class);
    }

    /**
     * A routine of the published version, the one the scheduler runs (ADR 0022).
     */
    public function publishedRoutine(string $name): ?RoutineData
    {
        return $this->publishedVersion()->first(['versions.id', 'versions.routines'])?->routine($name);
    }

    /**
     * @return HasMany<RoutineRun, $this>
     */
    public function routineRuns(): HasMany
    {
        return $this->hasMany(RoutineRun::class);
    }

    /**
     * @return HasMany<DeckSchedule, $this>
     */
    public function deckSchedules(): HasMany
    {
        return $this->hasMany(DeckSchedule::class);
    }

    /**
     * @return HasMany<AppDataAudit, $this>
     */
    public function appDataAudits(): HasMany
    {
        return $this->hasMany(AppDataAudit::class);
    }

    /**
     * Projects the user owns or was made a member of.
     *
     * @param  Builder<Project>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $query) => $query
            ->where($query->qualifyColumn('owner_id'), $user->id)
            ->orWhereHas('members', fn (Builder $members) => $members->where('user_id', $user->id)));
    }

    /**
     * Builds of projects created from the vitest template fail on tests and lint errors too.
     * Older projects never had those rules, so they keep the type check alone.
     */
    public function buildRunsChecks(): bool
    {
        return $this->template_version >= self::CHECKED_TEMPLATE_VERSION;
    }

    /**
     * Whether the owner turned the app's emails on (ADR 0012).
     */
    public function emailsEnabled(): bool
    {
        return $this->kind->serves(ProjectSection::Emails) && $this->emails_enabled_at !== null;
    }

    /**
     * The deck's file name for a download or an attachment: its name without path separators,
     * quotes or control characters.
     */
    public function deckFileName(DeckExportFormat $format): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1f\x7f\s]+/', ' ', str_replace(['/', '\\', '"'], ' ', $this->name)));

        return ($name === '' ? 'apresentacao' : $name).".{$format->value}";
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'app_access' => AppAccess::class,
            'kind' => ProjectKind::class,
            'app_db_max_mb' => 'int',
            'template_version' => 'int',
            'emails_enabled_at' => 'datetime',
        ];
    }
}
