<?php

declare(strict_types=1);

use App\Enums\DeckFrequency;
use App\Models\DeckSchedule;
use Carbon\CarbonImmutable;

// Times are written in Brasília (UTC-3) and stored in UTC.
function nextRun(array $schedule, string $now): string
{
    return (new DeckSchedule($schedule))->nextRunAfter(CarbonImmutable::parse($now, 'UTC'))->toIso8601String();
}

it('runs a daily schedule today when the time has not passed, else tomorrow', function (): void {
    // 09:00 in Brasília is 12:00 UTC.
    $daily = ['frequency' => DeckFrequency::Daily, 'time' => '09:00'];

    expect(nextRun($daily, '2026-12-09 11:00'))->toBe('2026-12-09T12:00:00+00:00')
        ->and(nextRun($daily, '2026-12-09 12:00'))->toBe('2026-12-10T12:00:00+00:00');
});

it('runs a weekly schedule on its weekday', function (): void {
    // 2026-12-09 is a Wednesday; Monday is 1.
    expect(nextRun(['frequency' => DeckFrequency::Weekly, 'time' => '08:30', 'weekday' => 1], '2026-12-09 10:00'))->toBe('2026-12-14T11:30:00+00:00')
        ->and(nextRun(['frequency' => DeckFrequency::Weekly, 'time' => '08:30', 'weekday' => 3], '2026-12-09 10:00'))->toBe('2026-12-09T11:30:00+00:00')
        ->and(nextRun(['frequency' => DeckFrequency::Weekly, 'time' => '08:30', 'weekday' => 3], '2026-12-09 11:30'))->toBe('2026-12-16T11:30:00+00:00');
});

it('runs a monthly schedule on its day, this month or the next', function (): void {
    expect(nextRun(['frequency' => DeckFrequency::Monthly, 'time' => '07:00', 'month_day' => 5], '2026-12-09 10:00'))->toBe('2027-01-05T10:00:00+00:00')
        ->and(nextRun(['frequency' => DeckFrequency::Monthly, 'time' => '07:00', 'month_day' => DeckSchedule::LAST_MONTH_DAY], '2027-02-09 10:00'))->toBe('2027-02-28T10:00:00+00:00');
});

it('takes the local day across midnight UTC', function (): void {
    // 01:00 UTC on Thursday is still Wednesday 22:00 in Brasília.
    expect(nextRun(['frequency' => DeckFrequency::Weekly, 'time' => '23:00', 'weekday' => 3], '2026-12-10 01:00'))->toBe('2026-12-10T02:00:00+00:00');
});

it('says when it runs as people read it', function (array $schedule, string $summary): void {
    expect((new DeckSchedule(['time' => '08:00', ...$schedule]))->summary())->toBe($summary);
})->with([
    [['frequency' => DeckFrequency::Daily], 'Todo dia às 08:00'],
    [['frequency' => DeckFrequency::Weekly, 'weekday' => 1], 'Toda segunda-feira às 08:00'],
    [['frequency' => DeckFrequency::Weekly, 'weekday' => 6], 'Todo sábado às 08:00'],
    [['frequency' => DeckFrequency::Monthly, 'month_day' => 10], 'Todo dia 10 do mês às 08:00'],
]);
