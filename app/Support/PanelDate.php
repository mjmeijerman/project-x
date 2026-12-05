<?php

declare(strict_types=1);

namespace App\Support;

/**
 * How the panel writes a date, in one place, for every list and every detail page.
 *
 * Filament's own default is `M j, Y H:i:s`, and the Dutch panel printed exactly that:
 * "dec. 5, 2026 12:38:54" - month first, with a Dutch month word under it. Dutch reads
 * the day first, and so does the English this instance ships, so the order is the day,
 * the month word, then the year: "5 dec. 2026" and "5 Dec 2026".
 *
 * The month word is not translated here and has no table to pick from: Filament formats
 * through `translatedFormat()`, so one format string arrives as "dec." for a Dutch
 * visitor and "Dec" for an English one. What this class decides is the order and the
 * clock, which is why a column never carries a format of its own - a second locale with
 * its own order belongs here, where one test can see both.
 *
 * The clock is to the minute. An operator reads when something happened, never how many
 * seconds later, and the seconds made every column in the panel twice as wide as the
 * thing it said.
 */
final class PanelDate
{
    /**
     * A day without a clock, for a column that is about a date: "5 dec. 2026".
     */
    public static function date(): string
    {
        return 'j M Y';
    }

    /**
     * The same day with the clock, to the minute: "5 dec. 2026 12:38".
     */
    public static function dateTime(): string
    {
        return self::date().' H:i';
    }
}
