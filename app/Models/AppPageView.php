<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One route a person opened in a published app, counted for the project's Análises (docs/design.md).
 */
final class AppPageView extends Model
{
    /** The company's days, as the deck schedules count them. */
    public const string TIMEZONE = DeckSchedule::TIMEZONE;

    /** A visit ends after this long without a page view. */
    public const int VISIT_GAP_MINUTES = 30;

    /** Raw page views older than this are rolled into daily totals and deleted. */
    public const int KEEP_DAYS = 90;

    public $timestamps = false;

    /**
     * `day` stays a Y-m-d string: a date cast would store a time too and break the day ranges.
     */
    protected function casts(): array
    {
        return [
            'starts_visit' => 'boolean',
            'viewed_at' => 'immutable_datetime',
        ];
    }
}
