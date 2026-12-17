# Administrator guide

How to set up and look after DutyBoard as an administrator. This guide grows with each part of the app. Right now it covers people, units, and the truck check checklist.

Only administrators see the **People**, **Units**, and **Checklist** links in the top bar. For how crews complete truck checks and supervisors review them, see the [user guide](USER-GUIDE.md).

## People

Every person signs in with their own account. There's no self sign-up, so an administrator creates each one.

**Add a person:** People → **Add a person**. Enter their full name, a username, their role (Crew, Supervisor, or Administrator), their certification, and a starting password. Give them the username and password in person, not by text or email. They can change the password from their **Account** page.

**Change someone's details, role, or password:** People → **Edit**. Leave the password fields blank to keep their current password. You can't remove your own administrator role; ask another administrator.

**Someone left:** People → **Deactivate**. They can't sign in, and if they're signed in they're signed out on their next click. Everything they entered stays in the records. **Reactivate** turns their access back on. You can't deactivate yourself.

**Someone lost their phone:** if they used two-step sign-in and lost both their phone and their recovery codes, open their account with **Edit** and choose **Turn off two-step sign-in**. They can sign in with their password and set it up again.

## Units

A unit is a truck: an ambulance, an engine, a squad. Crews pick a unit when they start a truck check, and schedules assign people to units.

**Add a unit:** Units → **Add a unit**. Enter a name or number (such as "Medic 1"), an optional description (such as "Type I ambulance"), and the station it's based at. On a new install you'll be asked to name your first station the first time you add a unit.

**Change a unit:** Units → **Edit** to change its name, description, or station. Two units can't have the same name.

**A unit is down for repairs or retired:** Units → **Take out of service**. It stops appearing on new truck checks and schedules, and the Units list shows the date it went out of service. Its past checks and mileage stay in the records. **Return to service** brings it back.

Units can't be deleted, because their history has to stay in the records. Take a retired unit out of service instead.

## Checklist

The checklist is the list of items crews work through on every truck check. Crews can't start a check until there is one, so set it up after your units.

**Set up or change the checklist:** Checklist in the top bar. Each row is one item:

- **Section** groups items on the crew's screen, such as Exterior, Oxygen, or Patient compartment. Start typing to pick a section you already have. A row with no section goes under General.
- **Item** is what the crew checks, such as "Suction" or "Main tank pressure (psi)". Two items in the same section can't have the same name.
- **Answered as** is one of **Pass / Fail / N/A**, **Number** (such as mileage or tank pressure), or **Text** (such as a seal number).

Fill in an empty row to add an item, or tick **Remove** to drop one, then choose **Save checklist**. New items go at the end of their section. There are five empty rows each time; save and come back for more.

**Versions:** each save makes a new version. Checks started after you save use the new version. Past checks keep the exact items they were completed with, so changing or removing an item never changes the records. The Versions table shows the last ten saves and who made them. Saving with nothing changed doesn't make a new version.

Keep patient information out of item names. DutyBoard never stores it.

## The audit trail

Every change on these screens is recorded with who made it and when: adding, changing, deactivating, and reactivating people, turning off someone's two-step sign-in, adding, changing, and taking units out of service or back, and saving the checklist (with the items added and removed). Submitting a truck check, reviewing one, entering and correcting run mileage, and removing a duplicate run are recorded too. So is every CSV download from **Reports**, with which report, the dates, and the unit, because the files hold staff names. Opening a report page isn't recorded. Passwords are never recorded.
