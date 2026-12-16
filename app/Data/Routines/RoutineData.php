<?php

declare(strict_types=1);

namespace App\Data\Routines;

use App\Data\Schedules\ScheduleData;
use App\Enums\Frequency;
use App\Enums\RoutineSource;

/**
 * A routine of an app, checked by the build and frozen in its version (ADR 0022): when it runs,
 * the rows it reads and what it does with them.
 */
final readonly class RoutineData
{
    /**
     * @param  array<string, mixed>  $read  one RoutineSource key => name, plus where or params
     * @param  list<array<string, array<string, mixed>>>  $actions  each one RoutineAction key => its fields
     */
    public function __construct(
        public string $name,
        public string $description,
        public ScheduleData $schedule,
        public array $read,
        public bool $onlyWithRows,
        public array $actions,
    ) {}

    /**
     * @param  array<string, mixed>  $stored
     */
    public static function fromStored(string $name, array $stored): self
    {
        /** @var array{frequency: string, time: string, weekday: ?int, monthDay: ?int} $schedule */
        $schedule = $stored['schedule'];

        return new self(
            name: $name,
            description: (string) $stored['description'],
            schedule: new ScheduleData(Frequency::from($schedule['frequency']), $schedule['time'], $schedule['weekday'], $schedule['monthDay']),
            read: (array) $stored['read'],
            onlyWithRows: (bool) $stored['onlyWithRows'],
            actions: array_values((array) $stored['actions']),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toStored(): array
    {
        return [
            'description' => $this->description,
            'schedule' => ['frequency' => $this->schedule->frequency->value, 'time' => $this->schedule->time, 'weekday' => $this->schedule->weekday, 'monthDay' => $this->schedule->monthDay],
            'read' => $this->read,
            'onlyWithRows' => $this->onlyWithRows,
            'actions' => $this->actions,
        ];
    }

    public function source(): RoutineSource
    {
        foreach (RoutineSource::cases() as $source) {
            if (isset($this->read[$source->value])) {
                return $source;
            }
        }

        throw new \LogicException("Routine {$this->name} has no source.");
    }

    public function sourceName(): string
    {
        return (string) $this->read[$this->source()->value];
    }

    /**
     * @return array{queries: list<string>, datasets: list<string>}
     */
    public function companySources(): array
    {
        return [
            'queries' => $this->source() === RoutineSource::CompanyQuery ? [$this->sourceName()] : [],
            'datasets' => $this->source() === RoutineSource::Dataset ? [$this->sourceName()] : [],
        ];
    }
}
