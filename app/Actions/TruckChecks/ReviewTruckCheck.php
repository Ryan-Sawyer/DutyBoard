<?php

namespace App\Actions\TruckChecks;

use App\Models\AuditLog;
use App\Models\TruckCheck;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * A supervisor marks a check's deficiencies reviewed, with a note on what
 * was done about them (A6).
 *
 * A check is reviewed once. The note, who wrote it, and when are kept with
 * the check, and the answers themselves never change.
 */
class ReviewTruckCheck
{
    public function handle(User $by, TruckCheck $check, string $note): TruckCheck
    {
        if (! $check->hasDeficiencies()) {
            throw ValidationException::withMessages([
                'review_note' => 'This check has no deficiencies to review.',
            ]);
        }

        // Two supervisors might open the same check. The first review stands,
        // so the second can't overwrite what the first one recorded.
        if ($check->isReviewed()) {
            throw ValidationException::withMessages([
                'review_note' => "This check was already reviewed by {$check->reviewer->name}.",
            ]);
        }

        $check->forceFill([
            'reviewed_at' => now(),
            'reviewed_by' => $by->id,
            'review_note' => trim($note),
        ])->save();

        AuditLog::record('Reviewed truck check', $check, [
            'unit' => $check->unit->name,
            'deficiencies' => $check->deficiency_count,
        ]);

        return $check;
    }
}
