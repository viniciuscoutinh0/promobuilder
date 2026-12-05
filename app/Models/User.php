<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppEnvironment;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Hidden(['password', 'remember_token'])]
final class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class)->withTimestamps();
    }

    /**
     * The AI tokens the person may spend per day: their own limit, or the platform's default.
     */
    public function effectiveDailyTokenLimit(): int
    {
        return $this->daily_token_limit ?? (int) config('promobuilder.default_daily_token_limit');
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
            'daily_token_limit' => 'int',
        ];
    }
}
