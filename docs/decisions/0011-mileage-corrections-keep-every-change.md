# 0011: Mileage corrections change the entry and keep every change

**Status:** Proposed · 2026-12-16

## Situation

A supervisor must be able to correct a run mileage entry, and the correction must keep the original value, who made it, when, and why (A8). A saved entry is otherwise locked. Corrections also interact with the odometer warnings (decision 0010): one run's end reading is the next run's expected start, so fixing one entry can fix, or cause, a warning on the unit's next entry.

## Decision

- **The entry holds the corrected values.** Lists, the unit's current odometer, and reports read the entry as it is now, so totals use corrected numbers without extra work.
- **Each correction is its own row** in `mileage_corrections`: the fields it changed, each with its value before and after, plus who, when, and a required reason. Rows are never changed or deleted, like the audit log. An entry's first correction shows what the crew originally entered. A mistake in a correction is fixed with another correction.
- **Every field the crew entered can be corrected:** unit, date, run number, start and end odometer, and crew. Who entered the entry and when stay as they were.
- **The readings are checked again** when corrected. If they still don't add up, the supervisor confirms them, the same way the crew does (decision 0010). An entry's stored warnings are the warnings for its current readings.
- **The unit's next entry is checked again too,** and the next entry wherever the corrected entry used to sit if the unit or date changed. Only its stored last end reading and warnings change, never its readings, and the audit log records it.
- **Two supervisors can't overwrite each other.** The form remembers how many corrections the entry had when it was opened. If another one was saved since, the form asks the supervisor to open the entry again.
- Supervisors and administrators can correct entries. Crew can see the corrections on entries they can see.

## What follows

- The mileage report (A11) can use the entries as they are, and still show which ones were corrected.
- The "With warnings" list shrinks as supervisors fix real mistakes, including the follow-on warning on the next run.
- An entry's history is in two places: the corrections on the entry's page, and the audit log, which also records rechecks of neighbouring entries.
- Entries are still never deleted. A run logged twice by mistake can't be removed yet; that would need a new decision.
