<?php

namespace App\Models\Concerns;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

/**
 * Keeps times in the database in UTC while the app works in the agency's
 * time zone (APP_TIMEZONE). See docs/decisions/0013.
 *
 * Reading a time column gives a Carbon in the agency's time zone, so a check
 * submitted at 7:30 PM in Chicago reads back as 7:30 PM on that day.
 * Writing one converts it to UTC first, whatever time zone it's in.
 *
 * Date columns, such as a run's date, have no time of day and so no time
 * zone. They're stored and read as the day given, unchanged.
 *
 * Every model uses this. A test checks that.
 */
trait StoresTimesInUtc
{
    /**
     * Read a value as a time in the agency's time zone. A string here is a
     * time column as the database holds it, which is UTC.
     */
    protected function asDateTime($value)
    {
        if (! is_string($value) || $this->isStandardDateFormat($value)) {
            return parent::asDateTime($value);
        }

        try {
            $date = Date::createFromFormat($this->getDateFormat(), $value, 'UTC');
        } catch (InvalidArgumentException) {
            $date = false;
        }

        return ($date ?: Date::parse($value, 'UTC'))->setTimezone(date_default_timezone_get());
    }

    /**
     * Turn a time into the string stored in the database, in UTC. A string
     * from the app, such as form input, is read as agency time. A plain day
     * (2026-12-16) is kept as that day.
     */
    public function fromDateTime($value)
    {
        if (empty($value)) {
            return $value;
        }

        if (is_string($value) && $this->isStandardDateFormat($value)) {
            return $value;
        }

        return $this->appTime($value)->setTimezone('UTC')->format($this->getDateFormat());
    }

    /**
     * A date column keeps the day it was given in the agency's time zone, so
     * a Carbon set on one becomes its own day, not the day in UTC.
     */
    public function setAttribute($key, $value)
    {
        if ($value instanceof DateTimeInterface && $this->hasCast($key, ['date', 'immutable_date'])) {
            $value = $value->format('Y-m-d');
        }

        return parent::setAttribute($key, $value);
    }

    /** A value given by the app, read as agency time when it carries no zone. */
    private function appTime(mixed $value): Carbon
    {
        return parent::asDateTime($value);
    }
}
