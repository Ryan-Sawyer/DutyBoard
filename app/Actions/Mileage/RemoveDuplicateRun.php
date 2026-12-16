<?php

namespace App\Actions\Mileage;

use App\Models\AuditLog;
use App\Models\MileageCorrection;
use App\Models\MileageEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An administrator removes a run that was logged twice (decision 0012).
 *
 * The row isn't deleted. Its run number, readings, warnings, and crew are
 * cleared, and it records who removed it, when, and why. The values it held
 * are kept as a correction row marked removes_duplicate, so the run's page
 * still shows what was entered, the same way corrections do (decision 0011).
 *
 * Removed runs drop out of the mileage list, the unit's odometer, and the
 * odometer checks. So the unit's next run is checked again against the run
 * before the duplicate.
 */
class RemoveDuplicateRun
{
    public function __construct(private RecheckRunMileage $recheck) {}

    public function handle(User $by, MileageEntry $entry, string $reason): MileageEntry
    {
        return DB::transaction(function () use ($by, $entry, $reason) {
            // Two administrators might remove the same run. The first one stands.
            $entry = MileageEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($entry->isRemoved()) {
                throw ValidationException::withMessages([
                    'removal' => "{$entry->removedBy->name} already removed this run as a duplicate.",
                ]);
            }

            $reason = trim($reason);
            $runNumber = $entry->run_number;
            $crew = $entry->crew()->pluck('users.id')->map(fn ($id) => (int) $id)->sort()->values()->all();

            $cleared = [
                'run_number' => ['from' => $runNumber, 'to' => null],
                'start_odometer' => ['from' => $entry->start_odometer, 'to' => null],
                'end_odometer' => ['from' => $entry->end_odometer, 'to' => null],
                'crew' => ['from' => $crew, 'to' => []],
            ];
            if ($entry->hasWarnings()) {
                $cleared['warnings'] = ['from' => $entry->warnings, 'to' => []];
            }

            // The run that follows this one in the unit's history. With the
            // duplicate gone, it's checked against the run before it.
            $follower = MileageEntry::afterInUnit($entry->unit_id, $entry->run_date->toDateString(), $entry->id)->first();

            MileageEntry::whileCorrecting(fn () => $entry->forceFill([
                'run_number' => null,
                'start_odometer' => null,
                'end_odometer' => null,
                'previous_end_odometer' => null,
                'warnings' => null,
                'removed_at' => now(),
                'removed_by_id' => $by->id,
                'removal_reason' => $reason,
            ])->save());

            $entry->crew()->detach();

            MileageCorrection::create([
                'mileage_entry_id' => $entry->id,
                'user_id' => $by->id,
                'reason' => $reason,
                'field_changes' => $cleared,
                'removes_duplicate' => true,
            ]);

            $entry->load('unit');

            AuditLog::record('Removed duplicate run mileage', $entry, [
                'unit' => $entry->unit->name,
                'run_number' => $runNumber,
                'run_date' => $entry->run_date->toDateString(),
                'reason' => $reason,
            ]);

            if ($follower) {
                $this->recheck->handle($follower, ['after_removing_duplicate' => "Run {$runNumber}"]);
            }

            return $entry;
        });
    }
}
