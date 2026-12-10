<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeckDeliveryStatus;
use Database\Factories\DeckDeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One run of a deck schedule: scheduled, or sent again by hand (requested_by).
 *
 * @property list<int>|null $sent_to Who already got it: a retry after a partial send skips them.
 */
final class DeckDelivery extends Model
{
    /** @use HasFactory<DeckDeliveryFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<DeckSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(DeckSchedule::class, 'deck_schedule_id');
    }

    /**
     * @return BelongsTo<Version, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(Version::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function sentCount(): int
    {
        return count($this->sent_to ?? []);
    }

    /**
     * @param  Builder<DeckDelivery>  $query
     */
    #[Scope]
    protected function inFlight(Builder $query): void
    {
        $query->whereIn('status', DeckDeliveryStatus::inFlight());
    }

    protected function casts(): array
    {
        return [
            'status' => DeckDeliveryStatus::class,
            'delivered_at' => 'datetime',
            'attempts' => 'integer',
            'sent_to' => 'array',
        ];
    }
}
