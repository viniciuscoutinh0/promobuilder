<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeckExportFormat;
use App\Enums\DeckFrequency;
use Database\Factories\DeckScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Sends the published deck by email on a fixed frequency, exported with the owner's access (ADR 0017).
 *
 * @property list<string> $formats
 */
final class DeckSchedule extends Model
{
    /** @use HasFactory<DeckScheduleFactory> */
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
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'deck_schedule_users');
    }

    /**
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'deck_schedule_groups');
    }

    /**
     * @return HasMany<DeckDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(DeckDelivery::class);
    }

    /**
     * @return list<DeckExportFormat>
     */
    public function exportFormats(): array
    {
        return array_values(array_filter(array_map(DeckExportFormat::tryFrom(...), $this->formats)));
    }

    protected function casts(): array
    {
        return [
            'frequency' => DeckFrequency::class,
            'formats' => 'array',
            'next_run_at' => 'datetime',
            'weekday' => 'integer',
            'month_day' => 'integer',
        ];
    }
}
