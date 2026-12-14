<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GrantStatus;
use Database\Factories\DataGrantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A person's request for a restricted source and the admin's decision; approved, it counts in every
 * project the person owns (ADR 0020).
 */
final class DataGrant extends Model
{
    /** @use HasFactory<DataGrantFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Dataset|NamedQuery, $this>
     */
    public function grantable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Requests an admin still has to decide: pending, for a source that is still active. A request for
     * a source switched off or removed decides nothing and stays out of the count.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeAwaitingDecision(Builder $query): void
    {
        $query->where('status', GrantStatus::Pending->value)
            ->whereHasMorph('grantable', [Dataset::class, NamedQuery::class], fn (Builder $source) => $source->available());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => GrantStatus::class,
            'decided_at' => 'datetime',
        ];
    }
}
