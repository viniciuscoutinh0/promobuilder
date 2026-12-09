<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\GroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use HasFactory;

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'can_create_projects' => 'bool',
        ];
    }

    /**
     * Published apps chosen for this group (project_app_groups).
     *
     * @return BelongsToMany<Project, $this>
     */
    public function appProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_app_groups');
    }

    /**
     * @return BelongsToMany<DeckSchedule, $this>
     */
    public function deckSchedules(): BelongsToMany
    {
        return $this->belongsToMany(DeckSchedule::class, 'deck_schedule_groups');
    }
}
