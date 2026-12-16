<?php

namespace App\Actions\Mileage;

use App\Enums\MileageWarning;
use App\Models\AuditLog;
use App\Models\MileageEntry;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A crew member enters the mileage for a run (A7).
 *
 * Miles are end minus start. Readings that don't add up get a warning: the
 * end is lower than the start, or the start isn't the unit's last end
 * reading. A warning doesn't block the entry. The crew member confirms the
 * readings and the entry is saved with its warnings, so a supervisor can
 * see it and correct it if needed (decision 0010).
 */
class EnterRunMileage
{
    /**
     * @param  array{run_date: string, run_number: string, start_odometer: int|string, end_odometer: int|string}  $readings
     * @param  list<int>  $crewIds
     * @param  bool  $confirmed  True once the crew member has seen the warnings and says the readings are right.
     */
    public function handle(User $by, Unit $unit, array $readings, array $crewIds, bool $confirmed = false): MileageEntry
    {
        // Out-of-service units don't get new entries. The form only lists
        // units in service; this catches one taken out while the form was open.
        if (! $unit->isInService()) {
            throw ValidationException::withMessages([
                'unit_id' => "{$unit->name} is out of service, so mileage can't be entered for it.",
            ]);
        }

        $start = (int) $readings['start_odometer'];
        $end = (int) $readings['end_odometer'];
        $previousEnd = MileageEntry::latestForUnit($unit, $readings['run_date'])->value('end_odometer');

        $warnings = $this->warnings($start, $end, $previousEnd);

        if ($warnings !== [] && ! $confirmed) {
            throw ValidationException::withMessages([
                'readings' => array_map(fn (MileageWarning $warning) => $warning->message($previousEnd), $warnings),
            ]);
        }

        return DB::transaction(function () use ($by, $unit, $readings, $crewIds, $start, $end, $previousEnd, $warnings) {
            $entry = MileageEntry::create([
                'unit_id' => $unit->id,
                'user_id' => $by->id,
                'run_date' => $readings['run_date'],
                'run_number' => trim($readings['run_number']),
                'start_odometer' => $start,
                'end_odometer' => $end,
                'previous_end_odometer' => $previousEnd,
                'warnings' => $warnings === [] ? null : array_map(fn (MileageWarning $warning) => $warning->value, $warnings),
                'entered_at' => now(),
            ]);

            $entry->crew()->attach(array_values(array_unique($crewIds)));

            AuditLog::record('Entered run mileage', $entry, array_filter([
                'unit' => $unit->name,
                'run_number' => $entry->run_number,
                'miles' => $entry->miles(),
                'warnings' => $entry->warnings,
            ]));

            return $entry;
        });
    }

    /** @return list<MileageWarning> */
    private function warnings(int $start, int $end, ?int $previousEnd): array
    {
        $warnings = [];

        if ($end < $start) {
            $warnings[] = MileageWarning::EndBelowStart;
        }

        // A unit's first entry has nothing to compare with.
        if ($previousEnd !== null && $start !== $previousEnd) {
            $warnings[] = MileageWarning::StartMismatch;
        }

        return $warnings;
    }
}
