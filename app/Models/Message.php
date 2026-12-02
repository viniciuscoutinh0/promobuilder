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
            'spec_state' => SpecDraftState::class,
            'answers' => 'array',
            'plan_mode' => 'bool',
        ];
    }
}
