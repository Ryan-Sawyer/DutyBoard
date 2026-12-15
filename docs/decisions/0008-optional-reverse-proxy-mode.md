# 0008: Optionally run behind a reverse proxy

**Status:** Proposed · 2026-12-15

## Situation

An install's web container gets its own HTTPS certificate and takes ports 80 and 443. That suits one install on its own server. It doesn't suit a server whose HTTPS is already handled by a reverse proxy, such as Nginx Proxy Manager, or a host that runs installs for several agencies: only one install can hold ports 80 and 443.

## Decision

Add an **optional add-on compose file**, `deploy/compose.behind-proxy.yaml`, turned on from `.env`. With it, the web container serves plain HTTP on a port of the operator's choosing, and the proxy handles HTTPS. The app and the web container trust the `X-Forwarded-*` headers only from the addresses in `DUTYBOARD_TRUSTED_PROXIES`. `COMPOSE_PROJECT_NAME` gives each install on a server its own containers and volumes.

An ordinary install doesn't change: no new required settings, and no proxy is trusted.

## Why

- Each install still has its own containers and database, so [0003](0003-one-install-per-agency.md) holds: no tenant logic.
- One add-on file keeps the usual commands working (`docker compose up -d`, backups, upgrades), instead of a second set of instructions.
- Trusting only listed addresses means a visitor can't fake being the proxy to change how links are built.

## What follows

- The add-on uses Compose's `!override`, so it needs Docker Compose 2.24.4 or newer.
- CI starts two installs behind a stand-in proxy on every pull request.
- The proxy, its certificates, and the firewall between it and the installs are the operator's to run.
