<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppEnvironment;
use App\Models\Concerns\MatchesEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Hidden(['password', 'remember_token'])]
final class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, MatchesEmail, Notifiable;

    /**
     * What the apps know of the signed-in person (pb.user.me() and user.<field> in table rules),
     * field => column; the profile part comes from Entra (ADR 0013).
     */
    public const array APP_PROFILE = [
        'email' => 'email',
        'department' => 'department',
        'jobTitle' => 'job_title',
        'office' => 'office_location',
        'managerEmail' => 'manager_email',
    ];

    /** A new person starts with no nakanos until something grants them (ADR 0010). */
    protected $attributes = [
        'nakanos' => 0,
    ];

    /**
     * @return array<string, ?string> field => value, as APP_PROFILE names them
     */
    public function appProfile(): array
    {
        return array_map(fn (string $column): ?string => $this->getAttribute($column), self::APP_PROFILE);
    }

    /**
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class)->withTimestamps();
    }

    /**
     * @return HasMany<ProjectMember, $this>
     */
    public function projectMemberships(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /**
     * The person's requests for restricted sources; approved, they count in all their projects (ADR 0020).
     *
     * @return HasMany<DataGrant, $this>
     */
    public function dataGrants(): HasMany
    {
        return $this->hasMany(DataGrant::class);
    }

    /**
     * @return HasMany<AiAssessment, $this>
     */
    public function aiAssessments(): HasMany
    {
        return $this->hasMany(AiAssessment::class);
    }

    /**
     * The assessment that counts: the open one, or the result of the last.
     *
     * @return HasOne<AiAssessment, $this>
     */
    public function latestAiAssessment(): HasOne
    {
        return $this->hasOne(AiAssessment::class)->latestOfMany('id');
    }

    /**
     * @return BelongsToMany<DeckSchedule, $this>
     */
    public function deckSchedules(): BelongsToMany
    {
        return $this->belongsToMany(DeckSchedule::class, 'deck_schedule_users');
    }

    /**
     * Whether the person may send a new request: what it then spends may take the balance below zero (ADR 0010).
     */
    public function hasNakanos(): bool
    {
        return $this->nakanos > 0;
    }

    /**
     * @return HasMany<NakanoTransaction, $this>
     */
    public function nakanoTransactions(): HasMany
    {
        return $this->hasMany(NakanoTransaction::class);
    }

    /**
     * The environments whose app data (the "Banco" panel) the person may see in this project.
     *
     * @return list<AppEnvironment>
     */
    public function appDataEnvironments(Project $project): array
    {
        return array_values(array_filter(
            AppEnvironment::cases(),
            fn (AppEnvironment $environment): bool => $this->can('viewAppData', [$project, $environment]),
        ));
    }

    /**
     * What an avatar shows: the first letters of the first and last name ("João Pedro Santos Jr." is "JS").
     * Words that do not start with a letter (an emoji) and name suffixes are skipped; letters are whole
     * graphemes, so "É" written with a combining accent stays one letter.
     *
     * @return Attribute<string, never>
     */
    protected function initials(): Attribute
    {
        return Attribute::get(function (): string {
            $words = array_values(array_filter(
                preg_split('/\s+/u', trim((string) $this->name)) ?: [],
                fn (string $word): bool => preg_match('/^\p{L}/u', $word) === 1
                    && ! in_array(mb_strtolower(rtrim($word, '.,')), ['jr', 'sr', 'filho', 'neto', 'ii', 'iii', 'iv'], true),
            ));

            if ($words === []) {
                return '';
            }

            $first = $words[0];
            $last = count($words) > 1 ? $words[count($words) - 1] : null;

            return mb_strtoupper(grapheme_substr($first, 0, 1).($last !== null ? grapheme_substr($last, 0, 1) : ''));
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'bool',
            'can_create_projects' => 'bool',
            'nakanos' => 'int',
            'ai_callout_dismissed_at' => 'datetime',
        ];
    }
}
