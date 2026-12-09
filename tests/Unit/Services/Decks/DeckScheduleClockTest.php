<?php

declare(strict_types=1);

use App\Enums\DeckFrequency;
use App\Services\Decks\DeckScheduleClock;
use Carbon\CarbonImmutable;

// Times are written in São Paulo (UTC-3) and stored in UTC.
function nextRun(DeckFrequency $frequency, string $time, string $now, ?int $weekday = null, ?int $monthDay = null): string
{
    return (new DeckScheduleClock)->next($frequency, $time, $weekday, $monthDay, CarbonImmutable::parse($now, 'UTC'))->toIso8601String();
}

it('runs a daily schedule today when the time has not passed, else tomorrow', function (): void {
    // 09:00 in São Paulo is 12:00 UTC.
    expect(nextRun(DeckFrequency::Daily, '09:00', '2026-12-09 11:00'))->toBe('2026-12-09T12:00:00+00:00')
        ->and(nextRun(DeckFrequency::Daily, '09:00', '2026-12-09 12:00'))->toBe('2026-12-10T12:00:00+00:00');
});

it('runs a weekly schedule on its weekday', function (): void {
    // 2026-12-09 is a Wednesday; Monday is 1.
    expect(nextRun(DeckFrequency::Weekly, '08:30', '2026-12-09 10:00', weekday: 1))->toBe('2026-12-14T11:30:00+00:00')
        ->and(nextRun(DeckFrequency::Weekly, '08:30', '2026-12-09 10:00', weekday: 3))->toBe('2026-12-09T11:30:00+00:00');
});

it('runs a monthly schedule on its day, this month or the next', function (): void {
    expect(nextRun(DeckFrequency::Monthly, '07:00', '2026-12-09 10:00', monthDay: 5))->toBe('2027-01-05T10:00:00+00:00')
        ->and(nextRun(DeckFrequency::Monthly, '07:00', '2026-12-09 10:00', monthDay: 28))->toBe('2026-12-28T10:00:00+00:00');
});
