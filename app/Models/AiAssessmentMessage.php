<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use Database\Factories\AiAssessmentMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AiAssessmentMessage extends Model
{
    /** @use HasFactory<AiAssessmentMessageFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<AiAssessment, $this>
     */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(AiAssessment::class, 'ai_assessment_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'status' => MessageStatus::class,
        ];
    }
}
