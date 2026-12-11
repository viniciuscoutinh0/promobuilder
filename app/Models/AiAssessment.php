<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiLevel;
use Database\Factories\AiAssessmentFactory;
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

    public function isFinished(): bool
    {
        return $this->finished_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => AiLevel::class,
            'found_videos' => 'array',
            'videos' => 'array',
            'finished_at' => 'datetime',
        ];
    }
}
