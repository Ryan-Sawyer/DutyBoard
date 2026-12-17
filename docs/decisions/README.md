# Decision records

Short notes on choices that shaped DutyBoard, and why they were made. They save contributors from re-arguing settled questions, and they tell future maintainers what to reconsider if circumstances change.

| # | Decision | Status |
|---|---|---|
| [0001](0001-laravel-and-livewire.md) | Build with Laravel and Livewire | Accepted |
| [0002](0002-postgresql-only.md) | Support PostgreSQL only | Accepted |
| [0003](0003-one-install-per-agency.md) | One install per agency, on the agency's server | Accepted |
| [0004](0004-sms-only-one-way.md) | Notifications by one-way SMS only | Accepted |
| [0005](0005-no-patient-data.md) | Never store patient information | Accepted |
| [0006](0006-sign-in-with-username.md) | Sign in with a username, not an email address | Accepted |
| [0007](0007-truck-checks-with-plain-forms.md) | Build truck checks with plain forms, and add Livewire when a screen needs it | Proposed |
| [0008](0008-optional-reverse-proxy-mode.md) | Optionally run behind a reverse proxy | Proposed |
| [0009](0009-backups-in-their-own-container.md) | Make backups in their own container | Accepted |
| [0010](0010-mileage-warnings-ask-to-confirm.md) | Odometer warnings ask the crew to confirm, and don't block the entry | Accepted |
| [0011](0011-mileage-corrections-keep-every-change.md) | Mileage corrections change the entry and keep every change | Proposed |
| [0012](0012-remove-duplicate-runs-by-clearing-them.md) | Remove a duplicate run by clearing it, not deleting it | Proposed |
| [0013](0013-agency-time-zone-with-utc-storage.md) | Work in the agency's time zone, and store times in UTC | Proposed |

## Adding one

Copy the format of an existing record, give it the next number, and open a pull request. A record is short: the situation, the decision, and what follows from it. To change a decision, add a new record that replaces the old one, and mark the old one **Superseded by 00XX**. Don't edit history.
