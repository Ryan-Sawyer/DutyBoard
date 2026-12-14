# Administrator guide

How to set up and look after DutyBoard as an administrator. This guide grows with each part of the app. Right now it covers people and units.

Only administrators see the **People** and **Units** links in the top bar.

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

## The audit trail

Every change on these screens is recorded with who made it and when: adding, changing, deactivating, and reactivating people, turning off someone's two-step sign-in, and adding, changing, and taking units out of service or back. Passwords are never recorded.
