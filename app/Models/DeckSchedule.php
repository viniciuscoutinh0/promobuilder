<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeckExportFormat;
use App\Enums\DeckFrequency;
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

    /** People pick the time in Brasília; next_run_at is stored in UTC. */
    public const string TIMEZONE = 'America/Sao_Paulo';

    /** Every month has a 28th. */
    public const int LAST_MONTH_DAY = 28;

    /** ISO weekday (1 is Monday) => name. */
    public const array WEEKDAYS = [1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 7 => 'Domingo'];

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
     * The first run strictly after $now, in UTC.
     */
    public function nextRunAfter(CarbonImmutable $now): CarbonImmutable
    {
        [$hour, $minute] = array_map(intval(...), explode(':', $this->time));
        $local = $now->setTimezone(self::TIMEZONE);
        $candidate = $local->setTime($hour, $minute);

        $candidate = match ($this->frequency) {
            DeckFrequency::Daily => $candidate,
            DeckFrequency::Weekly => $candidate->addDays(((int) $this->weekday - $candidate->dayOfWeekIso + 7) % 7),
            DeckFrequency::Monthly => $candidate->setDay((int) $this->month_day),
        };

        if ($candidate->lessThanOrEqualTo($local)) {
            $candidate = match ($this->frequency) {
                DeckFrequency::Daily => $candidate->addDay(),
                DeckFrequency::Weekly => $candidate->addWeek(),
                DeckFrequency::Monthly => $candidate->addMonthNoOverflow(),
            };
        }

        return $candidate->setTimezone('UTC');
    }

    /**
     * When it runs, as people read it: "Toda segunda-feira às 08:00".
     */
    public function summary(): string
    {
        return match ($this->frequency) {
            DeckFrequency::Daily => "Todo dia às {$this->time}",
            DeckFrequency::Weekly => $this->weekdayInSentence()." às {$this->time}",
            DeckFrequency::Monthly => "Todo dia {$this->month_day} do mês às {$this->time}",
        };
    }

    private function weekdayInSentence(): string
    {
        $name = mb_strtolower(self::WEEKDAYS[$this->weekday] ?? '');

        // Saturday and Sunday are masculine and take no "-feira".
        return $this->weekday >= 6 ? "Todo {$name}" : "Toda {$name}-feira";
    }

    protected function casts(): array
    {
        return [
            'frequency' => DeckFrequency::class,
            'formats' => AsEnumCollection::of(DeckExportFormat::class),
            'next_run_at' => 'datetime',
            'weekday' => 'integer',
            'month_day' => 'integer',
        ];
    }
}
