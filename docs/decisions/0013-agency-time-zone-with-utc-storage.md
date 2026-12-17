# 0013: Work in the agency's time zone, and store times in UTC

**Status:** Proposed · 2026-12-16

## Situation

DutyBoard ran in UTC everywhere. In a US agency, a truck check done at 7:30 PM showed as the next day at 01:30, landed on the next day in the truck check list and the report, and was counted as the next day's check. Every screen, date filter, report and CSV needed to use the agency's own day and clock. Each install serves one agency (decision 0003), so one time zone per install is enough.

## Decision

- **The agency's time zone is a setting, `APP_TIMEZONE`,** with a time zone name such as `America/Chicago`. It's Laravel's own setting, so PHP's clock, `now()`, `today()`, date rules in forms and every Carbon in the app use it. Without it, or with it empty, DutyBoard uses UTC, so an install that doesn't set it works as before.
- **A name PHP doesn't know stops the app** with a message naming `APP_TIMEZONE`, rather than quietly showing UTC.
- **Times are stored in UTC.** Every model uses `StoresTimesInUtc`: a time read from the database is UTC turned into agency time, and a time written is turned into UTC first. A test checks that every model uses it. The database session is pinned to UTC too, so a column's default time is UTC.
- **Dates have no time zone.** A run's date is stored as the day given, whatever the setting.
- **A time passed into a query is converted to UTC** by DutyBoard's PostgreSQL connection, so `where('submitted_at', '>=', $carbon)` compares the right moment.
- **A day is the agency's day.** Filters and reports that pick checks by day use a range from the start of that day to the start of the next, in agency time. SQL that takes the day of a time column converts it first: `(submitted_at at time zone 'UTC') at time zone ?`.

## What follows

- Existing installs already have every time in UTC, so setting `APP_TIMEZONE` later needs no data change. Earlier records show in agency time from then on. Changing the setting is safe for the same reason; only how times are shown and which day they count on changes.
- Daylight saving is handled by the time zone name. A day in agency time can be 23 or 25 hours, and the ranges follow that. Scheduling (Slice 3) builds on this: shifts store real start and end times in UTC.
- Contributors use plain Carbon and model attributes as usual. Two things to know: compare a date column with a date string (`2026-12-16`), not a Carbon; and a time read with raw SQL (such as `max(submitted_at)`) is a UTC string, so parse it with `'UTC'` and convert it.
- `BACKUP_TIME` runs in its own container and stays in UTC.
- Storing local times instead was ruled out. The columns have no time zone, so an hour would be ambiguous when the clocks go back, and every existing record would need converting.
