<?php

declare(strict_types=1);

namespace App\Data\Schedules;

use App\Enums\Frequency;
use Carbon\CarbonImmutable;

/**
 * When something runs: every day, week or month at a time in Brasília. Shared by the deck
 * schedules (ADR 0017) and the app routines (ADR 0022).
 */
final readonly class ScheduleData
{
    /** People pick the time in Brasília; next runs are stored in UTC. */
    public const string TIMEZONE = 'America/Sao_Paulo';

    /** Every month has a 28th. */
    public const int LAST_MONTH_DAY = 28;

    /** ISO weekday (1 is Monday) => name. */
    public const array WEEKDAYS = [1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 7 => 'Domingo'];

    public const string TIME_PATTERN = '/^([01]\d|2[0-3]):[0-5]\d$/';

    public function __construct(
        public Frequency $frequency,
        /** HH:MM in Brasília. */
        public string $time,
        /** ISO weekday, for weekly. */
        public ?int $weekday = null,
        /** 1 to 28, for monthly. */
        public ?int $monthDay = null,
    ) {}

    /**
     * The first run strictly after $now, in UTC.
     */
    public function nextRunAfter(CarbonImmutable $now): CarbonImmutable
    {
        [$hour, $minute] = array_map(intval(...), explode(':', $this->time));
        $local = $now->setTimezone(self::TIMEZONE);
        $candidate = $local->setTime($hour, $minute);

        $candidate = match ($this->frequency) {
            Frequency::Daily => $candidate,
            Frequency::Weekly => $candidate->addDays(((int) $this->weekday - $candidate->dayOfWeekIso + 7) % 7),
            Frequency::Monthly => $candidate->setDay((int) $this->monthDay),
        };

        if ($candidate->lessThanOrEqualTo($local)) {
            $candidate = match ($this->frequency) {
                Frequency::Daily => $candidate->addDay(),
                Frequency::Weekly => $candidate->addWeek(),
                Frequency::Monthly => $candidate->addMonthNoOverflow(),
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
            Frequency::Daily => "Todo dia às {$this->time}",
            Frequency::Weekly => $this->weekdayInSentence()." às {$this->time}",
            Frequency::Monthly => "Todo dia {$this->monthDay} do mês às {$this->time}",
        };
    }

    private function weekdayInSentence(): string
    {
        $name = mb_strtolower(self::WEEKDAYS[$this->weekday] ?? '');

        // Saturday and Sunday are masculine and take no "-feira".
        return $this->weekday >= 6 ? "Todo {$name}" : "Toda {$name}-feira";
    }
}
