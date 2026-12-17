<?php

namespace App\Database;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\PostgresConnection as BaseConnection;

/**
 * The PostgreSQL connection, with one change: a time passed into a query is
 * converted to UTC first, because every time column holds UTC
 * (docs/decisions/0013). Without this, a Carbon in the agency's time zone
 * would be compared as if its clock time were UTC.
 *
 * Compare date columns, such as a run's date, with a date string
 * (2026-12-16), not a Carbon.
 */
class PostgresConnection extends BaseConnection
{
    public function prepareBindings(array $bindings)
    {
        foreach ($bindings as $key => $value) {
            if ($value instanceof DateTimeInterface) {
                $bindings[$key] = DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'));
            }
        }

        return parent::prepareBindings($bindings);
    }
}
