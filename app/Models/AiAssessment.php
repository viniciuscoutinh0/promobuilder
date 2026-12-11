<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\Youtube\RecommendedVideoData;
use App\Data\Youtube\YoutubeVideoData;
use App\Enums\AiLevel;
use App\Enums\MessageRole;
use Database\Factories\AiAssessmentFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One conversation that measures a person's AI level and recommends videos.
 */
final class AiAssessment extends Model
{
    /** @use HasFactory<AiAssessmentFactory> */
    use HasFactory;

    /** The person's messages an assessment allows: the last one ends it, with or without a conclusion. */
    public const int MAX_USER_MESSAGES = 10;

    /** Given once, for the person's first assessment that concludes a level. */
    public const int REWARD_NAKANOS = 2000;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<AiAssessmentMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(AiAssessmentMessage::class);
    }

    /**
     * Whether this is the person's first assessment to conclude a level, the one that earns the reward.
     */
    public function earnedReward(): bool
    {
        return $this->level !== null && ! self::query()
            ->where('user_id', $this->user_id)
            ->whereNotNull('level')
            ->where('id', '<', $this->id)
            ->exists();
    }

    public function isFinished(): bool
    {
        return $this->finished_at !== null;
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function finished(Builder $query): void
    {
        $query->whereNotNull('finished_at');
    }

    public function userMessages(): int
    {
        return $this->messages()->where('role', MessageRole::User->value)->count();
    }

    /**
     * Every video a search of the assessment returned, by id: the only ones it may recommend.
     *
     * @return Attribute<array<string, YoutubeVideoData>, array<string, YoutubeVideoData>>
     */
    protected function foundVideos(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): array => array_map(YoutubeVideoData::fromArray(...), $value === null ? [] : json_decode($value, true, flags: JSON_THROW_ON_ERROR)),
            set: fn (array $videos): string => json_encode(array_map(fn (YoutubeVideoData $video): array => $video->toArray(), $videos), JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return Attribute<list<RecommendedVideoData>, list<RecommendedVideoData>>
     */
    protected function videos(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): array => array_map(RecommendedVideoData::fromArray(...), $value === null ? [] : json_decode($value, true, flags: JSON_THROW_ON_ERROR)),
            set: fn (array $videos): string => json_encode(array_map(fn (RecommendedVideoData $video): array => $video->toArray(), array_values($videos)), JSON_THROW_ON_ERROR),
        );
    }

    /**
     * The trail: the recommended videos grouped by theme, themes and videos in the order to watch.
     *
     * @return array<string, list<RecommendedVideoData>>
     */
    public function trail(): array
    {
        $trail = [];

        foreach ($this->videos as $video) {
            $trail[$video->theme][] = $video;
        }

        return $trail;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => AiLevel::class,
            'finished_at' => 'datetime',
        ];
    }
}
