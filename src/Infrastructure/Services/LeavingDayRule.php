<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Services;

/**
 * Which day somebody may have left on: neither before they joined nor one to come. The only answer for the
 * member's form, for correcting the day (memberships#154) and for the server. Calendar days of the display
 * zone, written `Y-m-d`, which compare as text.
 */
final class LeavingDayRule
{
    public static function latest(): string
    {
        return CalendarDate::today()->format('Y-m-d');
    }

    public static function isToCome(string $day): bool
    {
        return $day > self::latest();
    }

    /** They may leave the very day they joined */
    public static function isBeforeJoining(string $day, string $joinedOn): bool
    {
        return $day < $joinedOn;
    }
}
