# 0009: Make backups in their own container

**Status:** Accepted · 2026-12-15

## Situation

An install needs daily backups and a way to restore one (A14), and it should be as easy as other self-hosted apps: one short command to make a backup, nothing else to set up. The app image is Debian-based, and its PostgreSQL tools are older than the database server, so `pg_dump` there can't back up PostgreSQL 16. A Laravel job would also need a scheduler process and a folder the `www-data` user can write to on the host.

## Decision

Add a `backup` service to `deploy/compose.yaml`. It runs the same `postgres:16-alpine` image as the database, so its tools always match the server, with a short shell script kept inside the compose file. It makes a backup every day at `BACKUP_TIME` (UTC), keeps the newest `BACKUP_KEEP`, and writes them to a `backups` folder next to the compose file. `backup-now` and `restore` run the same script by hand.

## Why

- No new image to publish, and no extra file to download: an install still needs only `compose.yaml` and `.env`.
- Backups land on the host, where the operator's own tools can copy them off the server.
- Each backup is read back with `pg_restore --list` before it's kept. A restore is one transaction, and it refuses to run while the app is connected.

## What follows

- The script uses Compose's inline `configs` content, so installs need Docker Compose 2.23 or newer.
- Backups are the database only. Everything DutyBoard stores is in the database; if the app later keeps files, the backup must include them.
- Copying backups off the server stays with the operator.
- CI makes backups, checks that old ones are removed, wipes the install, and restores a backup on every pull request.
