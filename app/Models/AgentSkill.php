<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\AgentSkillFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A catalog skill: instructions an admin registers for the coding agent (ADR 0008).
 */
final class AgentSkill extends Model
{
    /** @use HasFactory<AgentSkillFactory> */
    use HasFactory;

    /**
     * @return HasMany<AgentSkillReference, $this>
     */
    public function references(): HasMany
    {
        return $this->hasMany(AgentSkillReference::class)->orderBy('path');
    }

    /**
     * Groups that may use the skill. None means everyone.
     *
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class)->withTimestamps();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Skills the agent may use: turned on in the catalog.
     *
     * @param  Builder<AgentSkill>  $query
     */
    #[Scope]
    protected function usable(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }

    /**
     * Loads the paths of the references, which CatalogSkillPrompt lists (their content is read on demand).
     *
     * @param  Builder<AgentSkill>  $query
     */
    #[Scope]
    protected function withReferencePaths(Builder $query): void
    {
        $query->with('references:id,agent_skill_id,path');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
        ];
    }
}
