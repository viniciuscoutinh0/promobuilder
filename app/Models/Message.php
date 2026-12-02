<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\SpecDraftState;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Catalog skills this answer followed, tagged on its request (ADR 0008).
     *
     * @return BelongsToMany<AgentSkill, $this>
     */
    public function skillsUsed(): BelongsToMany
    {
        return $this->belongsToMany(AgentSkill::class, 'agent_skill_message');
    }

    /**
     * The version this answer committed, if it changed files.
     *
     * @return HasOne<Version, $this>
     */
    public function version(): HasOne
    {
        return $this->hasOne(Version::class);
    }

    /**
     * Thumbs up/down of people on this answer.
     *
     * @return HasMany<MessageFeedback, $this>
     */
    public function feedback(): HasMany
    {
        return $this->hasMany(MessageFeedback::class);
    }

    /**
     * @return array<string, string>
     */
    /**
     * An agent answer the person stopped (not a cancelled round of questions, shown in its questionnaire).
     */
    public function isCancelledAnswer(): bool
    {
        return $this->status === MessageStatus::Cancelled && $this->role === MessageRole::Assistant && $this->questions === null;
    }

    /**
     * Cache key of a stop request for this answer (CancelGeneration writes it, the run polls it).
     */
    public function cancellationKey(): string
    {
        return "generation:{$this->id}:cancelled";
    }

    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'kind' => MessageKind::class,
            'autofix_attempt' => 'int',
            'status' => MessageStatus::class,
            'input_tokens' => 'int',
            'output_tokens' => 'int',
            'steps' => 'int',
            'tool_calls' => 'int',
            'cached_input_tokens' => 'int',
            'questions' => 'array',
            'activity' => 'array',
            'attachments' => 'array',
            'skills' => 'array',
            'spec_state' => SpecDraftState::class,
            'answers' => 'array',
            'plan_mode' => 'bool',
        ];
    }
}
