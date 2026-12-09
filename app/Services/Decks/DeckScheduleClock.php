<?php

declare(strict_types=1);

namespace App\Services\Decks;

use App\Enums\DeckFrequency;
use Carbon\CarbonImmutable;

/**
 * When a deck schedule runs next. People pick the time in São Paulo; the result is in UTC.
 */
final readonly class DeckScheduleClock
{
    public const string TIMEZONE = 'America/Sao_Paulo';

    /**
     * The first run strictly after $now.
     */
    public function next(DeckFrequency $frequency, string $time, ?int $weekday, ?int $monthDay, CarbonImmutable $now): CarbonImmutable
    {
        [$hour, $minute] = array_map(intval(...), explode(':', $time));
        $local = $now->setTimezone(self::TIMEZONE);
        $candidate = $local->setTime($hour, $minute);

        $candidate = match ($frequency) {
            DeckFrequency::Daily => $candidate,
            DeckFrequency::Weekly => $candidate->addDays((((int) $weekday) - $candidate->dayOfWeekIso + 7) % 7),
            DeckFrequency::Monthly => $candidate->setDay((int) $monthDay),
        };

        if ($candidate->lessThanOrEqualTo($local)) {
            $candidate = match ($frequency) {
                DeckFrequency::Daily => $candidate->addDay(),
                DeckFrequency::Weekly => $candidate->addWeek(),
                DeckFrequency::Monthly => $candidate->addMonthNoOverflow(),
            };
        }

        return $candidate->setTimezone('UTC');
    }
}
