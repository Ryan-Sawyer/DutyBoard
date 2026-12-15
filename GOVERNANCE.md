# Governance

This page says who does what on DutyBoard, how requests come in, and how changes get merged. It's short on purpose. If something here is unclear, open an issue.

## Roles

### Maintainer

The maintainer is currently [@Ryan-Sawyer](https://github.com/Ryan-Sawyer). The maintainer:

- sets the roadmap and decides what's in scope
- reviews and merges every pull request
- cuts releases
- handles security reports sent through the [security policy](SECURITY.md)
- manages repository settings, labels, and branch protection
- accepts or rejects [decision records](docs/decisions/)

Nothing reaches `main` without the maintainer's review and merge.

### Contributors

Anyone who opens an issue or a pull request is a contributor. Contributors:

- work on their own branch (or fork), one change per pull request
- include tests and docs with the change, as [CONTRIBUTING.md](CONTRIBUTING.md) describes
- link the issue the pull request closes

Contributors don't merge pull requests, push to `main`, change repository settings, or publish releases.

### AI-assisted contributions

The project uses AI coding assistants, such as Claude, as contributors. They follow exactly the same rules as everyone else:

- all work happens on a branch and arrives as a pull request
- feature work stays on its own branch, one feature per branch
- the pull request says it was AI-assisted
- the maintainer reviews and merges it, or doesn't

An AI assistant may triage issues, write scope and user documentation, and start work on items that are already in scope. It never merges, pushes to `main`, changes repository settings, or publishes a release. A person is accountable for everything that's merged.

If you use an AI tool for your own contribution, that's welcome. You're responsible for understanding the change and testing it, and please mention it in the pull request.

## How requests come in

Every feature request and bug report goes through a [GitHub issue](https://github.com/Ryan-Sawyer/DutyBoard/issues/new/choose), whoever it comes from: a crew member, an agency, or a developer. There's no side channel. The issue is the record of what was asked and what was decided.

- **Feature requests:** use the feature request form. Describe the problem from the station's side first, then the idea.
- **Bugs:** use the bug report form.
- **Security problems:** don't open an issue. Use private reporting, as the [security policy](SECURITY.md) explains.

The maintainer labels each issue and decides whether it's in scope, out of scope, or something for later. Code for anything that isn't on the [roadmap](docs/ROADMAP.md) waits until the issue has been discussed and accepted.

## Keeping the repository neutral

DutyBoard is built to be used by any fire or EMS agency. The repository doesn't name the agencies or organizations that use, fund, or request work on it. That holds in code, docs, issues, pull requests, commit messages, and sample data.

When you write an issue or a pull request, describe the need ("supervisors need to see who has worked 48 hours"), not who asked for it. Sample data is always made up. The release checklist already requires that the repository hold no agency data (A16).

## Decisions

Settled choices are written up as [decision records](docs/decisions/). To change one, open an issue that addresses the reasons in the record. New records arrive by pull request like any other change.

## Publishing a release

Only the maintainer publishes a release. Pushing a version tag starts the [release workflow](.github/workflows/release.yml), which builds the production images and publishes them to the GitHub Container Registry:

```bash
git checkout main && git pull
git tag -a v0.1.0 -m "DutyBoard 0.1.0"
git push origin v0.1.0
```

Then write the release notes on GitHub's releases page, including anything an install has to do by hand when it upgrades. Installs pick a version with `DUTYBOARD_VERSION` (see the [deployment guide](docs/DEPLOYMENT.md)). Most upgrades are only a new `DUTYBOARD_VERSION`, `docker compose pull` and `docker compose up -d`, so every release's notes end with these two lines, filled in, to tell an install when it needs more:

```
Compose files changed: no
New or changed settings in .env.example: none
```

When a compose file changed, say which one and that installs should download it again. For a new setting, give its name, what it does and whether it needs a value.

The first time the workflow runs, GitHub creates the `dutyboard` and `dutyboard-web` packages as private. Make both public in the package settings, so installs can download them without signing in.

## Changing this document

Changes to this page go through a pull request that the maintainer merges.
