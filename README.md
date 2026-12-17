# DutyBoard

Truck checks, run mileage, and shift scheduling for fire and EMS agencies.

DutyBoard is a web app that crews use from a phone in the truck bay and supervisors use from a desk. It runs as a set of containers on a server your agency controls. It is open source under the [Apache 2.0 license](LICENSE).

> **Status:** early development. Nothing here is ready for production use yet. See the [roadmap](docs/ROADMAP.md).

## What it does

- **Truck checks:** editable checklists answered as Pass / Fail / N/A, a number, or text. Every Fail needs a note, and supervisors review deficiencies. A truck check report shows checks, days without a check, and open deficiencies by unit, with CSV downloads.
- **Run mileage:** start and end odometer per run, with warnings for readings that don't add up. Corrections keep the original value and the reason, and a run entered twice can be removed without losing the record. A mileage report shows miles by unit for any date range, with totals and CSV downloads.
- **Shift scheduling:** monthly schedules built from shift templates and rotation patterns (for example, 48/96), with staffing warnings, draft and published states, and shift pickup and coverage requests that a supervisor approves.
- **Text notifications:** one-way SMS for calls for coverage, approvals, and published schedules.
- **Audit trail:** every create, submit, correct, approve, and delete is recorded with who and when.

DutyBoard is **not** a patient care record. It never stores patient information. See [Data boundaries](docs/ARCHITECTURE.md#data-boundaries).

## Try it locally

You need [Docker](https://docs.docker.com/get-docker/) and git. Nothing else.

```bash
git clone https://github.com/Ryan-Sawyer/DutyBoard.git
cd DutyBoard
cp .env.example .env
docker compose run --rm app php artisan key:generate --show   # paste the result into APP_KEY in .env
docker compose up -d
docker compose exec app php artisan db:seed                   # load made-up sample data
```

Then open http://localhost:8080 and sign in as `dwhitfield` (administrator), `tellis` (supervisor), or `jalvarez` (crew). Every sample account's password is `dutyboard`. The sample agency has one station, three units, and a dozen made-up staff.

The first run takes a few minutes while it installs PHP packages.

This local copy is for trying DutyBoard and for development. To run it for real on your agency's server, with HTTPS, follow the [deployment guide](docs/DEPLOYMENT.md).

## Documentation

| If you want to… | Read |
|---|---|
| Install DutyBoard on your agency's server, set it up for your staff, back it up, or upgrade it | [Deployment guide](docs/DEPLOYMENT.md) |
| Complete a truck check, or review one as a supervisor | [User guide](docs/USER-GUIDE.md) |
| Set up people, units, and the checklist as an administrator | [Administrator guide](docs/ADMIN-GUIDE.md) |
| Understand how the code is organized | [Architecture](docs/ARCHITECTURE.md) |
| Know why something was built the way it was | [Decision records](docs/decisions/) |
| See what's being built, and in what order | [Roadmap](docs/ROADMAP.md) |
| Contribute code, docs, or bug reports | [Contributing](CONTRIBUTING.md) |
| Know who reviews and merges, and how requests are handled | [Governance](GOVERNANCE.md) |
| Report a security problem | [Security policy](SECURITY.md) |

## License

Apache License 2.0. See [LICENSE](LICENSE).
