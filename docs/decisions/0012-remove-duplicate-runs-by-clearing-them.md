# 0012: Remove a duplicate run by clearing it, not deleting it

**Status:** Proposed · 2026-12-16

## Situation

Crews sometimes enter the same run twice. A correction (decision 0011) can't fix that: both entries are real records of what was typed, and changing one to match the other still leaves two runs. The duplicate counts twice in mileage, and it can put a false warning on the unit's next run. Entries are never deleted, because the record of what happened has to be trustworthy.

## Decision

- **An administrator can remove a run as a duplicate,** with a required reason. Supervisors and crew can't. A removed run can't be corrected or removed again.
- **The row stays.** Its run number, odometer readings, last end reading, warnings, and crew are cleared to null. Its id, unit, date, and who entered it and when stay, so the row still says which run it was.
- **The row records who removed it, when, and why** (`removed_by_id`, `removed_at`, `removal_reason`). The run's page shows "Duplicate removed by" their name and username, the time, and the reason.
- **What it held is kept,** the same way as a correction: a row in `mileage_corrections`, marked `removes_duplicate`, with each cleared value before and after. Like every correction, it's never changed or deleted. The audit log records the removal too.
- **Removed runs don't count.** They're left out of the mileage list (they have their own **Removed duplicates** tab), the unit's current odometer, the odometer checks on new and corrected entries, and future reports and totals.
- **The unit's next run is checked again** against the run before the duplicate, the same way a correction rechecks it. Only its stored last end reading and warnings change, and the audit log records it.

## What follows

- The mileage report (A11) must leave removed runs out. The `notRemoved` scope on `MileageEntry` does that.
- A removal can't be undone. A run removed by mistake is entered again, and the removed row stays as the record of the mistake.
- Keeping the cleared values in the history means "null" describes the run row, not the record as a whole. If the agency ever needs a removal to erase the values too, that's a new decision.
