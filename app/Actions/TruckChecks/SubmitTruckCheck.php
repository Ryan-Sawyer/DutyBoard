<?php

namespace App\Actions\TruckChecks;

use App\Enums\ChecklistItemType;
use App\Enums\CheckResult;
use App\Models\AuditLog;
use App\Models\ChecklistTemplateVersion;
use App\Models\TruckCheck;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A crew member submits a completed truck check (A5).
 *
 * The date, time, and who did it are filled in here, not by the form. Every
 * item is saved with its question copied from the checklist, so later edits
 * to the checklist never change this check. Once submitted, it's locked.
 */
class SubmitTruckCheck
{
    /**
     * @param  array<int|string, array{result?: string|null, value?: string|null, note?: string|null}>  $answers  Keyed by item position.
     */
    public function handle(User $by, Unit $unit, ChecklistTemplateVersion $version, array $answers): TruckCheck
    {
        // Out-of-service units don't get new checks (A3). The form only lists
        // units in service; this catches a unit taken out while the form was open.
        if (! $unit->isInService()) {
            throw ValidationException::withMessages([
                'unit_id' => "{$unit->name} is out of service, so it can't be checked.",
            ]);
        }

        $rows = [];

        foreach ($version->items() as $item) {
            $answer = $answers[$item['position']] ?? [];

            if ($item['type'] === ChecklistItemType::PassFail) {
                $result = CheckResult::from($answer['result']);

                // A note on a Pass is hidden on the form, so it isn't kept.
                $note = $result === CheckResult::Pass ? null : (trim((string) ($answer['note'] ?? '')) ?: null);
                $value = null;
            } else {
                $result = null;
                $note = null;
                $value = trim((string) ($answer['value'] ?? ''));
            }

            $rows[] = [
                'position' => $item['position'],
                'section' => $item['section'],
                'label' => $item['label'],
                'type' => $item['type'],
                'result' => $result,
                'value' => $value,
                'note' => $note,
            ];
        }

        $deficiencies = count(array_filter($rows, fn (array $row) => $row['result'] === CheckResult::Fail));

        return DB::transaction(function () use ($by, $unit, $version, $rows, $deficiencies) {
            $check = TruckCheck::create([
                'unit_id' => $unit->id,
                'user_id' => $by->id,
                'checklist_template_version_id' => $version->id,
                'deficiency_count' => $deficiencies,
                'submitted_at' => now(),
            ]);

            $check->answers()->createMany($rows);

            AuditLog::record('Submitted truck check', $check, [
                'unit' => $unit->name,
                'checklist_version' => $version->version,
                'deficiencies' => $deficiencies,
            ]);

            return $check;
        });
    }
}
