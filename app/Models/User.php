<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppEnvironment;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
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
