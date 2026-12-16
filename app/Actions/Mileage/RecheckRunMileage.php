<?php

namespace App\Actions\Mileage;

use App\Enums\MileageWarning;
use App\Models\AuditLog;
use App\Models\MileageEntry;
use App\Models\Unit;

/**
 * Check an entry's readings again against the unit's entry before it, after
 * a correction or a duplicate removal changed what comes before it.
 *
 * Only the entry's stored last end reading and warnings change, never its
 * readings, and the audit log records it. See decisions 0011 and 0012.
 */
class RecheckRunMileage
{
    /**
     * @param  array<string, mixed>  $because  What caused the recheck, added to the audit log entry.
     */
    public function handle(MileageEntry $entry, array $because): void
    {
        $previousEnd = MileageEntry::beforeInUnit($entry->unit_id, $entry->run_date->toDateString(), $entry->id)->value('end_odometer');
        $checked = MileageWarning::check($entry->start_odometer, $entry->end_odometer, $previousEnd);
        $warnings = $checked === [] ? null : array_map(fn (MileageWarning $warning) => $warning->value, $checked);

        if ($entry->previous_end_odometer === $previousEnd && $entry->warnings === $warnings) {
            return;
        }

        $before = $entry->warnings;

        MileageEntry::whileCorrecting(fn () => $entry->forceFill([
            'previous_end_odometer' => $previousEnd,
            'warnings' => $warnings,
        ])->save());

        AuditLog::record('Rechecked run mileage warnings', $entry, [
            'unit' => Unit::find($entry->unit_id)?->name,
            'run_number' => $entry->run_number,
            'warnings_before' => $before ?? [],
            'warnings_after' => $warnings ?? [],
            ...$because,
        ]);
    }
}
