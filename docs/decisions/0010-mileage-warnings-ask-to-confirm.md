# 0010: Odometer warnings ask the crew to confirm, and don't block the entry

**Status:** Accepted · 2026-12-16

## Situation

A run mileage entry should warn when the readings don't add up (A7): when the end reading is lower than the start, or when the start doesn't match the unit's last end reading. Most of the time a warning is a typo. But sometimes the readings really are right: a unit was moved without a run being logged, a run was logged late, or an odometer was replaced. If DutyBoard refused those entries, the crew couldn't log the run at all, and the record would have a gap.

## Decision

A warning **asks the crew member to confirm** the readings. The first time they save, the form comes back with the warning and a box: "These readings are right. Save the entry with the warning." Ticking it and saving again keeps the entry, with the warning stored on it. Supervisors see every entry with a warning in the run mileage list, and fix real mistakes with a correction (A8).

The last end reading is the unit's latest entry on or before the run's date, so a run logged a day late is compared with the run before it.

## What follows

- Crews are never stuck: every run can be logged, and typos are caught before they're saved.
- An entry with an end below its start counts as negative miles until a supervisor corrects it. The mileage report will point these out so totals aren't quietly wrong.
- It's a plain form with no JavaScript, like truck checks (decision 0007).
- If an agency wants a hard block instead, that would be a setting, and a new record.
