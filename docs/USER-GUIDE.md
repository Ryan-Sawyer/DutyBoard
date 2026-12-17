# User guide

How to use DutyBoard day to day, for crews and supervisors. This guide grows with each part of the app. Right now it covers truck checks and run mileage.

For setting up people, units, and the checklist, see the [administrator guide](ADMIN-GUIDE.md).

## Completing a truck check

DutyBoard works in your phone's browser; there's nothing to install.

1. Sign in, then tap **Start a truck check** on the dashboard, or **Truck check** in the top bar.
2. Pick the **unit** you're checking. Only units in service are listed.
3. Work down the list. For each item tap **Pass**, **Fail**, or **N/A**, or type the number or text it asks for.
4. When you tap **Fail**, say what's wrong in the note box. A Fail can't be submitted without a note, because the supervisor needs to know what to fix. You can add a note to an N/A too.
5. Tap **Submit check**.

You don't enter the date, time, or your name. DutyBoard fills those in when you submit.

If something is missing or needs fixing, the form shows you which items and keeps everything you already entered.

**After you submit,** the check is locked. Nobody can change the answers, including you and your supervisor. If you made a mistake, tell your supervisor. Right after you submit, DutyBoard shows you the check as it was sent.

**Keep patient information out of notes.** Write "suction canister cracked", not anything about a patient or a call. DutyBoard never stores patient information.

## Reviewing deficiencies (supervisors)

Every Fail on a check is a deficiency, and it waits for a supervisor.

**See what's waiting:** the dashboard shows how many checks have deficiencies to review. **Truck checks** in the top bar opens the list, starting with **Open deficiencies**.

**Review a check:** open it from the list. The deficiencies are at the top with the crew's notes, and every answer is below. Write what was done in the **Review note**, such as "Bulb replaced, unit cleared to run", then choose **Mark reviewed**. The note is required, and a check is reviewed once. Your name and the time are recorded with it.

Reviewing records that the deficiencies were dealt with. It doesn't change the crew's answers or take the unit out of service. If a unit isn't safe to run, an administrator can take it out of service from the Units screen.

## Looking back through checks (supervisors)

On the **Truck checks** screen:

- **Open deficiencies** lists checks still waiting for review.
- **All with deficiencies** adds the ones already reviewed.
- **All checks** lists every check, including those with no issues.

Narrow any list by **unit** and by **date** (From and To), then choose **Show**. Out-of-service units are in the unit list, so their history stays easy to find. The list shows 50 checks at a time, newest first; use **Older** and **Newer** to page through.

Dates and times are in your agency's time zone, which your administrator sets when installing DutyBoard. A check done at 7:30 PM shows 19:30 and counts on that day.

## Entering run mileage

Log each run's odometer readings from your phone after the run.

1. Tap **Enter run mileage** on the dashboard, or **Run mileage** in the top bar.
2. Pick the **unit**. Each unit in the list shows its last end reading, which should be where this run starts.
3. Check the **date of the run** (today is filled in) and enter the **run number**.
4. Enter the **start** and **end odometer**, in whole miles.
5. Tick everyone who was **on the run**. You're ticked already.
6. Tap **Save mileage**.

DutyBoard works out the miles and fills in your name and the time you saved it.

**If the readings don't add up,** DutyBoard warns you before saving:

- the end reading is lower than the start, or
- the start doesn't match the unit's last end reading.

Most of the time that's a typo, so fix the number and save again. If the readings really are right, for example because the unit was moved without a run being logged, tick **These readings are right** and save. The entry is kept with the warning, and a supervisor can see it.

**After you save,** the entry is locked. If you made a mistake, tell your supervisor, who can correct it. You'll see the correction on the entry, with who made it and why.

**Keep patient information out.** The run number is all DutyBoard needs. Never enter a patient's name or an address.

## Looking back through run mileage (supervisors)

**Run mileage** in the top bar lists every entry, newest first, with its miles. **With warnings** narrows it to entries saved with a warning, so you can check them. Narrow by **unit** and **date** the same way as truck checks. Open an entry to see its readings, the crew, and any warning.

The dashboard shows each unit's current odometer, taken from its latest entry. **Corrected** lists the entries a supervisor has corrected. **Removed duplicates** lists runs an administrator removed because they were entered twice; they're left out of the other tabs.

## Correcting a mileage entry (supervisors)

Saved entries are locked, but supervisors and administrators can correct one. DutyBoard keeps what the entry was before, who corrected it, when, and why.

1. Open the entry from **Run mileage** and tap **Correct this entry**.
2. The form starts with the entry's current values. Change only the ones that are wrong: unit, date, run number, start or end odometer, or the crew.
3. Enter the **reason**, such as "End reading typed wrong, checked against the dashboard". Don't include patient information.
4. Tap **Save correction**.

DutyBoard checks the readings again. If they still don't add up, it warns you the same way it warns the crew. Tick **These readings are right** and save again if they really are right.

**The unit's next run is checked too.** One run's end reading is where the next run should start. So when a typo in one entry gave the next entry a warning, correcting the first one clears the warning on the next. The next entry's readings never change.

**The entry's page shows every correction,** oldest first, with who made it, when, the reason, and each value before and after. The first correction shows what the crew originally entered. Corrections can't be changed or deleted. To fix one, correct the entry again. Entries can't be deleted, but a run entered twice can be removed by an administrator.

If another supervisor corrects the same entry while you have the form open, DutyBoard won't save yours over theirs. Open the entry again to see their correction, then correct it again if needed.

## Removing a duplicate run (administrators)

When the same run was entered twice, an administrator can remove one of the two. Correcting won't do it, because both entries would still count.

1. Open the duplicate from **Run mileage** and tap **Remove as duplicate**.
2. Check that it's the right run, then enter **why** it's a duplicate, such as "Same run entered twice, run 1041 at 14:02 is the one to keep". Don't include patient information.
3. Tap **Remove duplicate**.

**The run isn't deleted.** Its run number, readings, and crew are cleared, and its page shows **Duplicate removed by** your name and username, the time, and your reason. The values it held stay in its history, the same way corrections do. It stops counting in mileage and in the unit's odometer, and it moves to the **Removed duplicates** tab.

**The unit's next run is checked again** against the run before the duplicate. If the next crew started from the duplicate's reading, that run may now show a warning for a supervisor to look at.

A removal can't be undone or corrected. If a run was removed by mistake, enter it again.

## Mileage report (supervisors)

**Reports** in the top bar opens the mileage report, on the **Mileage** tab: miles by unit for a date range, with totals. Supervisors and administrators can see it; crew can't.

1. Pick the **From** and **To** dates. With no dates, the report covers this month so far.
2. Leave **Unit** on **All units**, or pick one. Out-of-service units are in the list, so their history can be reported on.
3. Choose **Show**.

Each unit gets a line with its number of **runs**, its **miles**, how many of those runs a supervisor **corrected**, and how many have a **warning**. The **Total** line adds them up. Units in service show even with no runs, as 0. A unit out of service shows when it had runs in the range. Select a unit's name to open its entries in **Run mileage** for the same dates.

**What counts:**

- **Corrected entries count with their corrected values.** The report never uses a value a supervisor has replaced.
- **Removed duplicates don't count** at all.
- **A run with an end reading below its start counts as negative miles** until a supervisor corrects it. The report lists those runs at the top, so the totals are never quietly wrong. Open each one and correct it, and the totals fix themselves.

**Download it as CSV** to open in Excel, Google Sheets, or another spreadsheet:

- **Download by unit (CSV)** is the same table as the page, with the Total line, plus a column for runs with an end below the start.
- **Download every run (CSV)** lists each run that counts, oldest first: date, unit, run number, start and end odometer, miles, crew, who entered it, whether it was corrected, and its warnings. Use it to check the totals or for your own records.

Both downloads cover the dates and unit shown on the page, and the file name says which. The run list holds staff names, so keep the files where only the people who need them can open them. Each download is recorded in the audit trail with who downloaded it.

## Truck check report (supervisors)

In **Reports**, choose the **Truck checks** tab. It shows, for a date range, how many truck checks each unit had, how many days it went without one, and its deficiencies. Supervisors and administrators can see it; crew can't. The dates and unit you picked carry over when you switch between the two reports.

Pick the dates and unit and choose **Show**, the same way as the mileage report. With no dates, it covers this month so far.

Each unit gets a line with:

- **Checks:** how many checks were submitted in the range.
- **Days with a check:** how many days had at least one check, out of the days counted. Two checks on the same day count as one day.
- **Days without:** the days counted that had no check. Days after today aren't counted, so a range that runs to the end of the month doesn't show the rest of the month as missed.
- **With deficiencies:** checks that had at least one Fail.
- **Still open:** checks with a Fail that no supervisor has marked reviewed yet.
- **Last check:** the newest check in the range.

Units in service show even with no checks, so a unit nobody checked stands out. A unit out of service shows when it had checks in the range. Select a unit's name to open its checks in **Truck checks** for the same dates.

A check's day is the day it was submitted in your agency's time zone, by the time shown on its record. A check done late in the evening counts on that day.

**Open deficiencies** lists every Fail that no supervisor has reviewed yet, from any date, not just the range, because an old Fail nobody has looked at is still open. With a unit picked, it lists just that unit's. Select the time to open the check and mark it reviewed. Once reviewed, it leaves the list.

**Download it as CSV:**

- **Download by unit (CSV)** is the same table as the page, with the Total line and the number of Fail answers.
- **Download every check (CSV)** lists each check in the range, oldest first: date, time, unit, who completed it, checklist version, number of deficiencies, whether it's open or reviewed, and the review.
- **Download every deficiency (CSV)** lists each Fail in the range, oldest first: date, time, unit, the item, the crew's note, who completed the check, whether it's open or reviewed, and the review.

All three cover the dates and unit shown on the page. The check and deficiency lists hold staff names, so keep the files where only the people who need them can open them. Each download is recorded in the audit trail with who downloaded it.
