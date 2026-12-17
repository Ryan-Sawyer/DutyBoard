# Architecture

A one-page map of how DutyBoard is built. Read this before your first change.

> Parts of this describe the planned layout. Sections are marked **(planned)** until the code exists, and this page is updated as each slice lands.

## The stack

| Piece | What it does |
|---|---|
| **Laravel** (PHP) | The application: routing, rules, database access |
| **Laravel Fortify** | Sign-in, two-step sign-in, password changes. DutyBoard supplies the screens |
| **Livewire** *(arrives with the first screen that needs it, likely scheduling; see [decision 0007](decisions/0007-truck-checks-with-plain-forms.md))* | Pages that update as you type, written in PHP and Blade, with no separate JavaScript app |
| **PostgreSQL** | The only supported database |
| **Caddy** | Web server in front of the app. Gets and renews HTTPS certificates automatically |
| **Docker Compose** | Runs everything on one server |

There's no Node.js, npm, or front-end build step. Styles are plain CSS in `public/css/app.css`: edit it and reload. Livewire's small JavaScript file will ship with its Composer package.

Why these choices: see [decisions 0001–0003](decisions/).

## Containers

**Development** (`compose.yaml`, today): `app` runs Laravel's built-in server on port 8080, `worker` runs background jobs, and `postgres` holds the data. Your copy of the code is mounted into the containers, so edits show up immediately.

**Production** (`deploy/compose.yaml`): PHP-FPM behind Caddy, with HTTPS. It runs the published images, so the server needs no copy of the code. The [deployment guide](DEPLOYMENT.md) walks through it.

```
            internet
               │  443
          ┌────▼────┐
          │  caddy  │  HTTPS, serves the app
          └────┬────┘
          ┌────▼────┐        ┌──────────┐        ┌──────────┐
          │   app   │───────▶│ postgres │◀───────│  backup  │  daily database backups
          └─────────┘        └────▲─────┘        └──────────┘  into ./backups
          ┌─────────┐             │
          │ worker  │─────────────┘  sends texts, runs scheduled jobs
          └─────────┘
```

`app` and `worker` run from the same image. `backup` runs the PostgreSQL image with a short script that lives in the compose file ([decision 0009](decisions/0009-backups-in-their-own-container.md)). Only Caddy is reachable from outside the server.

One `Dockerfile` builds every image, each from its own target:

| Target | Image | What's in it |
|---|---|---|
| `dev` | built locally by `compose.yaml` | PHP and Composer. Your code is mounted in |
| `app` | `ghcr.io/ryan-sawyer/dutyboard` | PHP-FPM, the code, and its packages (no development packages). Runs as `www-data`. Its start-up script (`docker/production/entrypoint.sh`) waits for the database, applies database changes in the `app` container only, and caches settings, routes, and screens |
| `web` | `ghcr.io/ryan-sawyer/dutyboard-web` | Caddy, its settings (`docker/production/Caddyfile`), and a copy of `public/` |

Pushing a version tag publishes `app` and `web` through `.github/workflows/release.yml` (see [Governance](../GOVERNANCE.md#publishing-a-release)). On every pull request, CI builds both and checks that a fresh install starts over HTTPS and that someone can sign in.

## How a request flows

A working example from the code today: an administrator deactivates someone.

1. The People screen posts to `/admin/users/{user}/deactivate`. **`routes/web.php`** sends it to `Admin\UserController@deactivate`.
2. The controller checks permission with **`App\Policies\UserPolicy`** (administrators only).
3. It hands the work to the **action** **`App\Actions\Users\DeactivateUser`**, which holds the rule ("you can't deactivate yourself"), saves the change, and writes an **audit log** entry.
4. The controller redirects back with a message, shown by **`resources/views/partials/messages.blade.php`**.
5. On that person's next click, **`App\Http\Middleware\EnsureAccountIsActive`** signs them out.

Truck checks follow the same shape:

1. The crew's phone posts to `/truck-checks`. **`routes/web.php`** sends it to `TruckCheckController@store`.
2. **`App\Http\Requests\TruckCheckRequest`** validates the answers against the checklist version the form was opened with (for example, "a Fail needs a note").
3. The work is done by an **action** in **`app/Actions/`**, here `SubmitTruckCheck`. Actions are where business rules live. Each one does one thing and is named for it.
4. The action saves through **models** in **`app/Models/`** (`TruckCheck`, `TruckCheckAnswer`) and writes an **audit log** entry. A Fail answer is the deficiency; there's no separate deficiency table.
5. Anything slow, like sending texts, will be **queued** as a job in **`app/Jobs/`**, and the `worker` container runs it.

Rule of thumb: **controllers handle the screen, actions handle the rules.** If you're looking for "why can't a crew member do X", look in `app/Actions/` and `app/Policies/`.

## Folders that matter

| Folder | What's in it |
|---|---|
| `app/Enums/` | Fixed lists with rules attached: `Role`, `Certification` (which certification can fill which seat), and `MileageWarning` |
| `app/Models/` | One class per table: `User`, `Station`, `Unit`, `AuditLog`, `ChecklistTemplate`, `ChecklistTemplateVersion`, `TruckCheck`, `TruckCheckAnswer`, `MileageEntry`, `MileageCorrection`, and later `Assignment`, … |
| `app/Actions/` | Business rules, one class per thing a person can do: `CreateUser`, `DeactivateUser`, `SaveChecklist`, `SubmitTruckCheck`, `ReviewTruckCheck`, `EnterRunMileage`, `CorrectRunMileage`, `RemoveDuplicateRun`, and later `ApproveShiftRequest`, … |
| `app/Reports/` | Reports and the numbers in them, such as `MileageReport` (miles by unit for a date range) and `TruckCheckReport` (checks and deficiencies by unit for a date range). The CSV writer is `app/Support/Csv.php` |
| `app/Policies/` | Who's allowed to do what, by role and shift |
| `app/Http/Controllers/` | Screens that are plain forms, such as People, Units, and truck checks |
| `app/Livewire/` | Screens that update as you type *(planned)* |
| `app/Providers/FortifyServiceProvider.php` | How sign-in works: username lookup, the deactivated-account check, rate limits |
| `app/Console/Commands/` | Commands such as `dutyboard:create-admin` for a new install |
| `app/Jobs/` | Background work, such as texts |
| `app/Notifications/` | Text message wording, in one place |
| `database/migrations/` | Table definitions, in order |
| `database/seeders/` | Made-up sample data for development. Refuses to run in production |
| `resources/views/` | Blade templates for every screen |
| `public/css/app.css` | All styles, with light and dark themes |
| `lang/en/` | Wording for built-in messages, such as sign-in errors |
| `tests/Feature/` | One test file per feature. Test names match acceptance criteria |
| `docs/` | This page, decisions, roadmap, install and admin guides |

## Main tables

| Area | Tables |
|---|---|
| People | `users`: name, username, role, certification level, mobile number, deactivated date, two-step sign-in. *Built.* |
| Places and things | `stations`, `units`. *Built.* |
| Truck checks | `checklist_templates`, `checklist_template_versions`, `truck_checks`, `truck_check_answers` |
| Mileage | `mileage_entries`, `mileage_entry_crew`, and `mileage_corrections`. *Built.* |
| Scheduling | `shifts` (A, B, C, with a supervisor), `shift_templates`, `rotation_patterns`, `schedule_months` (draft or published), `assignments` |
| Requests | `coverage_requests`, `shift_requests` (pickups and offers to cover, with approval) |
| Notifications | `calls_for_coverage`, `text_messages` (every text sent and its delivery status) |
| Records | `audit_log` *(built)*, `settings` |

### Rules the schema follows

- **Schedules are rows, not documents.** One `assignments` row per person, per seat, per day: date, station, unit, seat, and user. The rotation pattern generates them. Pickups, coverage, and hours totals all query this one table.
- **History is append-only.** Corrections, template versions, and the audit log only ever add rows. A run entered twice is cleared, not deleted, and keeps who removed it (decision 0012). A submitted truck check stores the questions exactly as they were asked, so editing a template never changes past checks.
- **Times are stored in UTC,** and each agency has a time zone setting (`APP_TIMEZONE`, decision 0013). Hours are counted from real start and end times. A 24-hour shift that crosses a daylight-saving change is 23 or 25 hours, and the pay-period totals reflect that.
- **Stations exist from the start,** even for an agency with one, so larger departments don't require a migration later.

## Text messages

All texting goes through one interface, `App\Contracts\TextMessageSender`, so the texting provider can be changed later without touching the rest of the app.

- **One class per provider.** It sends a text, and it reads the provider's delivery reports and opt-out (STOP) reports. Nothing outside that class knows which provider is in use.
- **The provider is a setting.** An install picks its provider with `DUTYBOARD_TEXT_PROVIDER` in `.env`, such as `twilio`, plus that provider's own keys. Switching providers means changing settings, not code.
- **Records don't depend on the provider.** Phone numbers are stored in international format (+1…), and each row in `text_messages` records which provider sent it.
- **Providers:** Twilio is the first. In development, the `log` provider writes messages to `storage/logs/texts.log` instead of sending them. Adding a provider means writing one class and adding its name to the setting.

See [decision 0004](decisions/0004-sms-only-one-way.md).

## Data boundaries

DutyBoard must never hold patient information.

- There are no fields for patient names, dates of birth, addresses, incident locations, complaints, or treatment.
- The **run number** is the only link to a call. The call record stays in the agency's patient care reporting system.
- Every free-text field (check notes, correction and duplicate removal reasons, request reasons, calls for coverage) shows a reminder that patient information isn't allowed.
- Texts never include patient information.
- Development and tests use made-up data only.

See [decision 0005](decisions/0005-no-patient-data.md).
