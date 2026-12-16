<?php

namespace App\Actions\Mileage;

use App\Enums\MileageWarning;
use App\Models\AuditLog;
use App\Models\MileageCorrection;
use App\Models\MileageEntry;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A supervisor corrects a run mileage entry, with a reason (A8).
 *
 * The entry takes the corrected values, and a MileageCorrection row keeps
 * what changed, from what, to what, who, when, and why. Nothing is ever
 * overwritten without a record: an entry's first correction shows what the
 * crew originally entered.
 *
 * The readings are checked again, the same way as when the crew entered
 * them. Readings that still don't add up ask the supervisor to confirm
 * (decision 0010). A correction can also fix or cause a warning on the
 * unit's next entry, so that entry is checked again too. See decision 0011.
 */
class CorrectRunMileage
{
    /**
     * @param  array{unit_id: int|string, run_date: string, run_number: string, start_odometer: int|string, end_odometer: int|string}  $values
     * @param  list<int>  $crewIds
     * @param  int  $seenCorrections  How many corrections the entry had when the supervisor opened the form.
     * @param  bool  $confirmed  True once the supervisor has seen the warnings and says the readings are right.
     */
    public function handle(
        User $by,
        MileageEntry $entry,
        array $values,
        array $crewIds,
        string $reason,
        int $seenCorrections,
        bool $confirmed = false,
    ): MileageEntry {
        return DB::transaction(function () use ($by, $entry, $values, $crewIds, $reason, $seenCorrections, $confirmed) {
            // Two supervisors might open the same entry. The first correction
            // stands, so the second can't overwrite it without seeing it.
            $entry = MileageEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $corrections = $entry->corrections()->with('user')->get();

            if ($corrections->count() !== $seenCorrections) {
                throw ValidationException::withMessages([
                    'correction' => "{$corrections->last()->user->name} corrected this entry while you had it open. Open it again to see the new values.",
                ]);
            }

            $before = $this->values($entry);
            $after = [
                'unit_id' => (int) $values['unit_id'],
                'run_date' => $values['run_date'],
                'run_number' => trim($values['run_number']),
                'start_odometer' => (int) $values['start_odometer'],
                'end_odometer' => (int) $values['end_odometer'],
                'crew' => $this->sortedIds($crewIds),
            ];

            $changes = [];
            foreach ($after as $field => $value) {
                if ($before[$field] !== $value) {
                    $changes[$field] = ['from' => $before[$field], 'to' => $value];
                }
            }

            if ($changes === []) {
                throw ValidationException::withMessages([
                    'correction' => 'Nothing was changed. Change the values that are wrong, or go back to the entry.',
                ]);
            }

            // Check the readings where the entry will sit in the unit's history.
            $previousEnd = MileageEntry::beforeInUnit($after['unit_id'], $after['run_date'], $entry->id)->value('end_odometer');
            $warnings = MileageWarning::check($after['start_odometer'], $after['end_odometer'], $previousEnd);

            if ($warnings !== [] && ! $confirmed) {
                throw ValidationException::withMessages([
                    'readings' => array_map(fn (MileageWarning $warning) => $warning->message($previousEnd), $warnings),
                ]);
            }

            $newWarnings = $this->stored($warnings);
            if ($entry->warnings !== $newWarnings) {
                $changes['warnings'] = ['from' => $entry->warnings ?? [], 'to' => $newWarnings ?? []];
            }

            // The entries that follow this one now, and that will follow it
            // after the correction. A different unit or date moves it.
            $followers = collect([
                MileageEntry::afterInUnit($entry->unit_id, $entry->run_date->toDateString(), $entry->id)->first(),
                MileageEntry::afterInUnit($after['unit_id'], $after['run_date'], $entry->id)->first(),
            ])->filter()->unique('id');

            MileageEntry::whileCorrecting(fn () => $entry->forceFill([
                'unit_id' => $after['unit_id'],
                'run_date' => $after['run_date'],
                'run_number' => $after['run_number'],
                'start_odometer' => $after['start_odometer'],
                'end_odometer' => $after['end_odometer'],
                'previous_end_odometer' => $previousEnd,
                'warnings' => $newWarnings,
            ])->save());

            $entry->crew()->sync($after['crew']);

            MileageCorrection::create([
                'mileage_entry_id' => $entry->id,
                'user_id' => $by->id,
                'reason' => trim($reason),
                'field_changes' => $changes,
            ]);

            $entry->load('unit');

            AuditLog::record('Corrected run mileage', $entry, [
                'unit' => $entry->unit->name,
                'run_number' => $entry->run_number,
                'changed' => array_keys($changes),
                'reason' => trim($reason),
            ]);

            foreach ($followers as $follower) {
                $this->recheck($follower, $entry);
            }

            return $entry;
        });
    }

    /**
     * Check another entry's readings against the entry before it, after a
     * correction moved or changed what comes before it. This only updates
     * its stored warnings and last end reading. Its own readings stay as
     * they were.
     */
    private function recheck(MileageEntry $entry, MileageEntry $corrected): void
    {
        $previousEnd = MileageEntry::beforeInUnit($entry->unit_id, $entry->run_date->toDateString(), $entry->id)->value('end_odometer');
        $warnings = $this->stored(MileageWarning::check($entry->start_odometer, $entry->end_odometer, $previousEnd));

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
            'after_correcting' => "Run {$corrected->run_number}",
        ]);
    }

    /**
     * The values a correction can change, in the same shape as the form.
     *
     * @return array{unit_id: int, run_date: string, run_number: string, start_odometer: int, end_odometer: int, crew: list<int>}
     */
    private function values(MileageEntry $entry): array
    {
        return [
            'unit_id' => $entry->unit_id,
            'run_date' => $entry->run_date->toDateString(),
            'run_number' => $entry->run_number,
            'start_odometer' => $entry->start_odometer,
            'end_odometer' => $entry->end_odometer,
            'crew' => $this->sortedIds($entry->crew()->pluck('users.id')->all()),
        ];
    }

    /**
     * @param  array<int|string>  $ids
     * @return list<int>
     */
    private function sortedIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return $ids;
    }

    /**
     * Warnings as they're stored on an entry: a list of values, or null.
     *
     * @param  list<MileageWarning>  $warnings
     * @return list<string>|null
     */
    private function stored(array $warnings): ?array
    {
        return $warnings === [] ? null : array_map(fn (MileageWarning $warning) => $warning->value, $warnings);
    }
}
