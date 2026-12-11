<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use Carbon\CarbonImmutable;
use Database\Factories\AiAssessmentMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AiAssessmentMessage extends Model
{
    /** @use HasFactory<AiAssessmentMessageFactory> */
    use HasFactory;

    /**
     * Longer than the job's timeout: an answer still pending or running by then is dead, and would
     * lock the chat for good.
     */
    public const int STALE_AFTER_MINUTES = 10;

    public function isAnswering(): bool
    {
        return ! $this->status->isFinal() && $this->updated_at->isAfter($this->staleBefore());
    }

    /**
     * A turn that failed or whose job died: it must run again.
     */
    public function isLost(): bool
    {
        return $this->status === MessageStatus::Failed || (! $this->status->isFinal() && ! $this->isAnswering());
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function answering(Builder $query): void
    {
        $query->whereIn('status', MessageStatus::activeValues())->where('updated_at', '>=', $this->staleBefore());
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function stale(Builder $query): void
    {
        $query->whereIn('status', MessageStatus::activeValues())->where('updated_at', '<', $this->staleBefore());
    }

    private function staleBefore(): CarbonImmutable
    {
        return now()->subMinutes(self::STALE_AFTER_MINUTES);
    }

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
            'options' => 'array',
        ];
    }
}
