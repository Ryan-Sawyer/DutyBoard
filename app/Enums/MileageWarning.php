<?php

namespace App\Enums;

/**
 * Odometer readings that don't add up (A7).
 *
 * A warning doesn't stop an entry from being saved. The crew member sees it,
 * confirms the readings are right, and the entry is saved with the warning
 * so a supervisor can look at it. See decision 0010. A supervisor's
 * correction checks the readings again (decision 0011).
 */
enum MileageWarning: string
{
    /** The end reading is lower than the start reading. */
    case EndBelowStart = 'end_below_start';

    /** The start reading isn't the unit's end reading from its last entry. */
    case StartMismatch = 'start_mismatch';

    /**
     * The warnings for a set of readings. A unit's first entry has no
     * previous end reading, so there's nothing to compare its start with.
     *
     * @return list<self>
     */
    public static function check(int $start, int $end, ?int $previousEnd): array
    {
        $warnings = [];

        if ($end < $start) {
            $warnings[] = self::EndBelowStart;
        }

        if ($previousEnd !== null && $start !== $previousEnd) {
            $warnings[] = self::StartMismatch;
        }

        return $warnings;
    }

    /** What the crew member and supervisor are told, in plain words. */
    public function message(?int $previousEnd = null): string
    {
        return match ($this) {
            self::EndBelowStart => 'The end reading is lower than the start reading.',
            self::StartMismatch => $previousEnd === null
                ? "The start reading doesn't match the unit's last end reading."
                : 'The start reading doesn\'t match the unit\'s last end reading of '.number_format($previousEnd).'.',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::EndBelowStart => 'End below start',
            self::StartMismatch => "Start doesn't match last end",
        };
    }
}
