<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\Schedules\ScheduleData;
use App\Enums\DeckExportFormat;
use App\Enums\Frequency;
use Carbon\CarbonImmutable;
use Database\Factories\DeckScheduleFactory;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Sends the published deck by email on a fixed frequency, exported with the owner's access (ADR 0017).
 *
 * @property Collection<int, DeckExportFormat> $formats
 */
final class DeckSchedule extends Model
{
    /** @use HasFactory<DeckScheduleFactory> */
    use HasFactory;

    public const string TIMEZONE = ScheduleData::TIMEZONE;

    public const int LAST_MONTH_DAY = ScheduleData::LAST_MONTH_DAY;

    public const array WEEKDAYS = ScheduleData::WEEKDAYS;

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

    public function nextRunAfter(CarbonImmutable $now): CarbonImmutable
    {
        return $this->schedule()->nextRunAfter($now);
    }

    public function summary(): string
    {
        return $this->schedule()->summary();
    }

    private function schedule(): ScheduleData
    {
        return new ScheduleData($this->frequency, $this->time, $this->weekday, $this->month_day);
    }

    protected function casts(): array
    {
        return [
            'frequency' => Frequency::class,
            'formats' => AsEnumCollection::of(DeckExportFormat::class),
            'next_run_at' => 'datetime',
            'weekday' => 'integer',
            'month_day' => 'integer',
        ];
    }
}
