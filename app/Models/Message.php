<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\Chat\AnswerData;
use App\Data\Chat\QuestionData;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\SpecDraftState;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
     * How the chat and the version history name a request the platform sent to fix a failed build.
     */
    public const string AUTOFIX_TITLE = 'Correção automática do build';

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
     * @return HasMany<MessageFeedback, $this>
     */
    public function feedback(): HasMany
    {
        return $this->hasMany(MessageFeedback::class);
    }

    /**
     * What the answer charged in nakanos (ADR 0010).
     *
     * @return HasMany<NakanoTransaction, $this>
     */
    public function nakanoTransactions(): HasMany
    {
        return $this->hasMany(NakanoTransaction::class);
    }

    /**
     * An agent answer the person stopped (not a cancelled round of questions, shown in its questionnaire).
     */
    public function isCancelledAnswer(): bool
    {
        return $this->status === MessageStatus::Cancelled && $this->role === MessageRole::Assistant && $this->questions === null;
    }

    /**
     * A round of questions still open to answers: finished, and neither answered nor cancelled
     * (whether a message came after it is the conversation's to say).
     */
    public function awaitsAnswers(): bool
    {
        return $this->role === MessageRole::Assistant && $this->questions !== null && $this->status === MessageStatus::Completed;
    }

    /**
     * Which attempt to fix the build this request is, from 1; 0 for any other request.
     */
    public function autofixAttempt(): int
    {
        return $this->kind === MessageKind::Autofix ? max(1, (int) $this->autofix_attempt) : 0;
    }

    /**
     * The round of questions an agent answer asked (ADR 0005).
     *
     * @return Attribute<list<QuestionData>|null, list<QuestionData|array<string, mixed>>|null>
     */
    protected function questions(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?array => $value === null
                ? null
                : array_map(QuestionData::fromArray(...), array_values(json_decode($value, true, flags: JSON_THROW_ON_ERROR))),
            set: fn (?array $questions): ?string => $questions === null
                ? null
                : json_encode(array_map(
                    fn (QuestionData|array $question): array => $question instanceof QuestionData ? $question->toArray() : QuestionData::fromArray($question)->toArray(),
                    array_values($questions),
                ), JSON_THROW_ON_ERROR),
        );
    }

    /**
     * A person's answers to a round, by question id.
     *
     * @return Attribute<array<string, AnswerData>|null, array<string, AnswerData|array<string, mixed>>|null>
     */
    protected function answers(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?array => $value === null
                ? null
                : array_map(AnswerData::fromArray(...), json_decode($value, true, flags: JSON_THROW_ON_ERROR)),
            set: fn (?array $answers): ?string => $answers === null
                ? null
                : json_encode(array_map(
                    fn (AnswerData|array $answer): array => $answer instanceof AnswerData ? $answer->toArray() : AnswerData::fromArray($answer)->toArray(),
                    $answers,
                ), JSON_THROW_ON_ERROR),
        );
    }

    /**
     * Ids of the catalog skills tagged on a request (ADR 0008).
     *
     * @return Attribute<list<int>|null, list<int>|null>
     */
    protected function skills(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?array => $value === null
                ? null
                : array_values(array_map(intval(...), json_decode($value, true, flags: JSON_THROW_ON_ERROR))),
            set: fn (?array $skills): ?string => $skills === null || $skills === [] ? null : json_encode(array_values($skills), JSON_THROW_ON_ERROR),
        );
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
            'cache_write_tokens' => 'int',
            'reasoning_tokens' => 'int',
            'activity' => 'array',
            'finished_at' => 'datetime',
            'attachments' => 'array',
            'spec_state' => SpecDraftState::class,
            'plan_mode' => 'bool',
        ];
    }
}
