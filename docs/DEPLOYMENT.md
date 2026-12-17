# Deployment guide

How to put DutyBoard into service for an agency: plan the server, install it, set it up for your staff, and keep it running and up to date. Written for an agency's IT person: you'll need to be comfortable typing commands on a Linux server, and nothing more. Each install serves one agency ([decision 0003](decisions/0003-one-install-per-agency.md)).

DutyBoard runs as five containers from one compose file:

| Container | What it does |
|---|---|
| `web` | Caddy. The only one reachable from outside. Gets and renews the HTTPS certificate by itself |
| `app` | The DutyBoard app (PHP-FPM). Applies database changes each time it starts |
| `worker` | Background jobs, such as sending texts |
| `postgres` | The database. Never reachable from outside the server |
| `backup` | Makes a backup of the database every day, and restores one when you ask |

The server needs no copy of DutyBoard's code: it downloads ready-made images for the version you pick.

> To try DutyBoard on your own computer with sample data instead, follow [Try it locally](../README.md#try-it-locally). This guide is for a real install.

**In this guide:** [Plan the server](#plan-the-server) · [Install](#install) · [Set DutyBoard up for your agency](#set-dutyboard-up-for-your-agency) · [Before staff start using it](#before-staff-start-using-it) · [Everyday commands](#everyday-commands) · [Backups](#backups) · [Upgrading](#upgrading) · [When something goes wrong](#when-something-goes-wrong) · [Running behind a reverse proxy](#running-behind-a-reverse-proxy)

## Plan the server

### What you need

- **A Linux server** with a 64-bit Intel/AMD or ARM processor, 2 GB of memory and 20 GB of disk. Ubuntu 24.04 LTS or Debian 12 are good choices.
- **Docker Engine with the Compose plugin**, Compose 2.23 or newer. Follow Docker's own steps for your system: [Install Docker Engine](https://docs.docker.com/engine/install/). Check it with `docker compose version`.
- **A web address** for DutyBoard, such as `dutyboard.example.org`, and access to its DNS settings.
- **Ports 80 and 443 open** from the internet to the server. Caddy needs both to get the HTTPS certificate from Let's Encrypt, and staff use 443.
- **A DutyBoard version number**, such as `0.1.0`. The [releases page](https://github.com/Ryan-Sawyer/DutyBoard/releases) lists them. Use the newest one that isn't marked as a pre-release.

### Where to run it

Any of these work, as long as the server meets the list above:

- **A small cloud server** from any provider. The easiest choice: it's already reachable from the internet, and crews can use DutyBoard on cell data from anywhere.
- **A virtual machine at the station or the agency's office**, with ports 80 and 443 forwarded to it from the internet connection there. Its uptime is then the building's power and internet.
- **A small ARM computer**, such as a Raspberry Pi 4 or 5 running a 64-bit operating system. The images are built for ARM too.

Whichever you choose, staff need to reach it from their phones in the truck bay, so plan for it to be up around the clock.

If a reverse proxy such as Nginx Proxy Manager already handles HTTPS for your sites, or you want several installs on one server, see [Running behind a reverse proxy](#running-behind-a-reverse-proxy).

### What isn't supported yet

- **A server reachable only inside your network**, with no way in from the internet. The certificate needs Let's Encrypt to reach the server. If you need this, open an issue.
- **Email.** DutyBoard doesn't send email, so there's no mail server to set up ([decision 0004](decisions/0004-sms-only-one-way.md)).
- **Text messages.** They're on the [roadmap](ROADMAP.md) (Slice 5). This guide will cover setting them up when they arrive.
- **Copying backups off the server.** DutyBoard makes daily backups on the server itself. Copying them somewhere else is up to you; see [Backups](#backups).

## Install

Work through these on the server, in order. If you've installed apps with Docker before, this is all of it in one place. The numbered steps below explain each part.

```bash
# Before you start: the web address points at this server, and ports 80 and 443 are open.
VERSION=0.1.0
DOMAIN=dutyboard.example.org
TIMEZONE=America/Chicago
sudo mkdir -p /opt/dutyboard && cd /opt/dutyboard
sudo curl -fsSL -o compose.yaml "https://raw.githubusercontent.com/Ryan-Sawyer/DutyBoard/v$VERSION/deploy/compose.yaml"
sudo curl -fsSL -o .env "https://raw.githubusercontent.com/Ryan-Sawyer/DutyBoard/v$VERSION/deploy/.env.example"
sudo chmod 600 .env
sudo sed -i \
  -e "s|^DUTYBOARD_VERSION=.*|DUTYBOARD_VERSION=${VERSION:?Set VERSION first}|" \
  -e "s|^DUTYBOARD_DOMAIN=.*|DUTYBOARD_DOMAIN=${DOMAIN:?Set DOMAIN first}|" \
  -e "s|^APP_TIMEZONE=.*|APP_TIMEZONE=${TIMEZONE:?Set TIMEZONE first}|" \
  -e "s|^APP_KEY=$|APP_KEY=base64:$(openssl rand -base64 32)|" \
  -e "s|^DB_PASSWORD=$|DB_PASSWORD=$(openssl rand -hex 24)|" \
  .env
sudo docker compose up -d
# Once https://your web address shows the sign-in page:
sudo docker compose exec app php artisan dutyboard:create-admin
```

There's nothing to edit by hand and no key to copy and paste. HTTPS is set up by itself.

### 1. Point the web address at the server

In your DNS settings, add an **A record** for the web address with the server's public IPv4 address (and an **AAAA record** if it has IPv6). Check it from any computer:

```bash
nslookup dutyboard.example.org
```

It should show the server's address before you go on. DNS changes can take a while to appear.

### 2. Open the firewall

If the server runs a firewall, allow ports 80 and 443. On Ubuntu with `ufw`:

```bash
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow 443/udp
```

Keep SSH (port 22) open too, or you'll lock yourself out. A cloud provider may have its own firewall settings in its control panel; open the same ports there.

### 3. Download the compose file and settings

Make a folder for DutyBoard and download the two files for your version. Set `VERSION` to the version you picked, `DOMAIN` to the web address, without `https://`, and `TIMEZONE` to your agency's time zone. The next step uses all three.

```bash
VERSION=0.1.0
DOMAIN=dutyboard.example.org
TIMEZONE=America/Chicago
sudo mkdir -p /opt/dutyboard
cd /opt/dutyboard
sudo curl -fsSL -o compose.yaml "https://raw.githubusercontent.com/Ryan-Sawyer/DutyBoard/v$VERSION/deploy/compose.yaml"
sudo curl -fsSL -o .env "https://raw.githubusercontent.com/Ryan-Sawyer/DutyBoard/v$VERSION/deploy/.env.example"
sudo chmod 600 .env
```

`.env` holds your settings, including the encryption key and the database password. Only administrators of the server should be able to read it.

The time zone is a name such as `America/New_York`, `America/Chicago`, `America/Denver`, `America/Phoenix` or `America/Los_Angeles`. On the server, `timedatectl list-timezones` lists them all. Every screen, date filter, report and CSV uses it, so a truck check done at 7:30 PM counts on that day.

### 4. Fill in the settings

This one command fills in all five settings in `.env`: the version, web address and time zone from step 3, a new encryption key, and a new database password.

```bash
sudo sed -i \
  -e "s|^DUTYBOARD_VERSION=.*|DUTYBOARD_VERSION=${VERSION:?Set VERSION first}|" \
  -e "s|^DUTYBOARD_DOMAIN=.*|DUTYBOARD_DOMAIN=${DOMAIN:?Set DOMAIN first}|" \
  -e "s|^APP_TIMEZONE=.*|APP_TIMEZONE=${TIMEZONE:?Set TIMEZONE first}|" \
  -e "s|^APP_KEY=$|APP_KEY=base64:$(openssl rand -base64 32)|" \
  -e "s|^DB_PASSWORD=$|DB_PASSWORD=$(openssl rand -hex 24)|" \
  .env
```

It always sets the version, web address and time zone from `VERSION`, `DOMAIN` and `TIMEZONE`, and stops if any is empty. It only makes a key and a password where `.env` has none, so running it again never replaces the ones you have. Check that every line has a value:

```bash
sudo grep -E '^(DUTYBOARD_VERSION|DUTYBOARD_DOMAIN|APP_TIMEZONE|APP_KEY|DB_PASSWORD)=' .env
```

**Keep a copy of `.env` somewhere safe and private**, such as your agency's password manager. Without `APP_KEY`, encrypted data in a backup can't be read. Don't change `APP_KEY` or `DB_PASSWORD` after the first start.

### 5. Start DutyBoard

```bash
sudo docker compose up -d
```

The first start downloads the images and sets up the database, which takes a few minutes. Watch it with:

```bash
sudo docker compose logs -f web app
```

You're ready when the app shows `ready to handle connections` and the web server shows `certificate obtained successfully` for your web address. Press Ctrl+C to stop watching; DutyBoard keeps running.

Open `https://` and your web address in a browser. You should see the DutyBoard sign-in page with a padlock in the address bar.

### 6. Create the first administrator

There's no sign-up page, so make the first account from the server:

```bash
sudo docker compose exec app php artisan dutyboard:create-admin
```

It asks for a full name, a username, a certification, and a password (at least 12 characters, with letters and numbers). You only run this once. Everyone else is added from the People screen.

## Set DutyBoard up for your agency

Do these in order. The [administrator guide](ADMIN-GUIDE.md) has the detail for each screen.

1. **Sign in** at `https://` and your web address with the administrator you just made.
2. **Turn on two-step sign-in.** Open **Account** and set it up with an authenticator app on your phone. Save the recovery codes somewhere private. Administrators can see everyone's details, so this account matters most.
3. **Add a second administrator.** People → **Add a person**, with the role Administrator. Ask them to turn on two-step sign-in too. With two, nobody is locked out if one person loses their phone.
4. **Add your units.** Units → **Add a unit** for each truck. The first time, DutyBoard asks you to name your station.
5. **Set up the truck check checklist.** **Checklist** in the top bar. Crews can't start a truck check until there is one.
6. **Add your people.** People → **Add a person** for each crew member and supervisor, with their role and certification. Give each person their username and starting password in person, not by text or email. They can change the password from their **Account** page.
7. **Do the first real truck check together.** Have a crew member complete a check on their phone while you watch, and a supervisor review it. Checks are locked once submitted and stay in the records, so use a real check rather than a test one.

## Before staff start using it

- [ ] The sign-in page opens at `https://` and your web address, with a padlock and no warning.
- [ ] A copy of `.env` is saved somewhere safe and private, off the server.
- [ ] You've made a [backup](#backups) and copied it off the server.
- [ ] There are at least two administrators, both with two-step sign-in turned on.
- [ ] Your units and the checklist are set up.
- [ ] Everyone has an account, and knows to keep patient information out of notes. DutyBoard never stores it ([decision 0005](decisions/0005-no-patient-data.md)).

## Everyday commands

Run these from `/opt/dutyboard`.

| To… | Run |
|---|---|
| See whether everything is running | `sudo docker compose ps` |
| See recent messages from the app | `sudo docker compose logs --tail 100 app` |
| Make a backup now | `sudo docker compose exec backup backup-now` |
| Restart everything | `sudo docker compose restart` |
| Stop DutyBoard | `sudo docker compose down` (your data stays) |
| Start it again | `sudo docker compose up -d` |

The containers start again by themselves after the server reboots. Never run `docker compose down -v`: the `-v` deletes the database.

### Changing a setting

To change a setting in `.env`, such as `SESSION_LIFETIME` (minutes before an idle sign-in expires), edit the file and run `sudo docker compose up -d`. That starts the app again with the new setting; `restart` alone doesn't read `.env` again. Never change `APP_KEY` or `DB_PASSWORD` on a running install.

**Time zone.** `APP_TIMEZONE` is your agency's time zone, such as `America/Chicago`. An install from before this setting has no such line and shows times in UTC: add `APP_TIMEZONE=America/Chicago` (with your zone) to `.env` and run `sudo docker compose up -d`. DutyBoard stores every time in UTC, so the records you already have show in your time zone straight away, and changing the setting later is safe. A misspelled name stops the app; `sudo docker compose logs --tail 20 app` shows a message naming `APP_TIMEZONE`. `BACKUP_TIME` stays in UTC.

## Backups

The `backup` container makes a backup of the database every day at 08:00 UTC (early morning in the US), and keeps the newest 14. They're files in the `backups` folder next to `compose.yaml`, such as `/opt/dutyboard/backups/dutyboard-2026-12-15-080000.dump`. Each one is read back before it's kept, so a damaged backup is never saved.

To make one now, such as before an upgrade:

```bash
cd /opt/dutyboard
sudo docker compose exec backup backup-now
```

To change when it runs or how many it keeps, set `BACKUP_TIME` (a 24-hour time in UTC, not your agency's time zone) or `BACKUP_KEEP` in `.env`, then run `sudo docker compose up -d`. To see the backups it has made, run `sudo docker compose logs backup`.

**Copy backups off the server.** A backup on the same server won't help if the server is lost. Copy the `backups` folder somewhere else regularly, for example with `rsync` or your backup software, and keep it with your copy of `.env`: a backup is only useful together with the `APP_KEY` from the same install. The database holds everything DutyBoard stores; there are no other files to back up.

### Restoring a backup

This replaces everything in the database with the backup, so staff lose anything entered since it was made.

```bash
cd /opt/dutyboard
sudo docker compose stop web app worker
sudo docker compose exec backup restore dutyboard-2026-12-15-080000.dump
sudo docker compose up -d
```

`restore` with no name lists the backups, newest first. It refuses to run while DutyBoard is still using the database.

**On a new server**, for example after losing the old one: install DutyBoard as usual, but use your saved `.env` instead of making a new one, and pick the same version as before or a newer one. Before step 5, copy the backup into a `backups` folder next to `compose.yaml`. After step 5, restore it with the commands above, and skip creating an administrator: your accounts come back with the backup.

## Upgrading

Most upgrades are three steps:

1. Back up the database (above).
2. Set `DUTYBOARD_VERSION` in `.env` to the new version.
3. Download the new images and start them:
   ```bash
   cd /opt/dutyboard
   sudo docker compose pull
   sudo docker compose up -d
   ```

Before you start, read the release notes for every version between yours and the new one, on the [releases page](https://github.com/Ryan-Sawyer/DutyBoard/releases). A release that changes the compose files or adds a setting says so there, with what to do. For such a release, download the new compose file before step 3, and keep your `.env`:

```bash
cd /opt/dutyboard
VERSION=0.2.0
sudo curl -fsSL -o compose.yaml "https://raw.githubusercontent.com/Ryan-Sawyer/DutyBoard/v$VERSION/deploy/compose.yaml"
```

Behind a reverse proxy, download `compose.behind-proxy.yaml` the same way when the notes say it changed.

You can set `DUTYBOARD_VERSION=latest` to always run the newest release. Pinning a version number is safer: with `latest`, a `pull` can skip several versions at once without your reading their notes, and going back is harder.

The app applies database changes when it starts. Staff may see an error page for a minute while it does.

## When something goes wrong

**The browser says the site can't be reached, or shows a certificate warning.** Check the web server's messages with `sudo docker compose logs web`. Most often the web address doesn't point at this server yet (step 1), or port 80 or 443 is blocked (step 2). Caddy keeps trying, so once you fix it, the certificate arrives within a few minutes.

**`APP_KEY is empty`.** The app stopped because `.env` has no encryption key. Set `VERSION` and `DOMAIN` as in step 3, run the command in step 4, then run `sudo docker compose up -d`.

**`Set DUTYBOARD_VERSION in .env`** (or `DUTYBOARD_DOMAIN`, or `DB_PASSWORD`). That setting is empty in `.env`. Fill it in (step 4) and start again.

**The app keeps saying `Waiting for the database...`.** Check the database's messages with `sudo docker compose logs postgres`. Every fifth try, the app also prints the error it got.

**Something else.** Look at `sudo docker compose logs` for the error, and open an issue with what you see. Remove passwords, keys, names, and anything else private from logs before you share them, and never post patient information.

## Trying the production setup without a web address

On a test machine, set `DUTYBOARD_DOMAIN=localhost` in `.env`. Caddy makes a certificate of its own instead of asking Let's Encrypt, so your browser shows a warning you'll have to accept. Don't use this for a real install.

## Running behind a reverse proxy

Use this when a reverse proxy, such as Nginx Proxy Manager, handles HTTPS in front of DutyBoard. It also lets several installs share one server, each on its own port, with the proxy sending each web address to the right one. Each install still has its own containers and database.

How it works: the proxy holds the HTTPS certificate and forwards visitors to the install over plain HTTP, on a port you choose. The install believes only the proxy about how visitors arrived, so links stay on `https://` and nobody else can fake it.

You need Docker Compose 2.24.4 or newer (`docker compose version`).

### 1. Download the extra file

Follow [Install](#install) as usual, but skip steps 1 and 2 for this server: the web address points at the proxy instead, and ports 80 and 443 stay closed here. In step 3, download one more file into the install's folder:

```bash
sudo curl -fsSL -o compose.behind-proxy.yaml "https://raw.githubusercontent.com/Ryan-Sawyer/DutyBoard/v$VERSION/deploy/compose.behind-proxy.yaml"
```

For several installs, give each its own folder, such as `/opt/dutyboard-station1` and `/opt/dutyboard-station2`.

### 2. Add the proxy settings

In step 4, fill in `.env` as usual, with `DUTYBOARD_DOMAIN` set to the address staff will use. Then remove the `#` from these lines at the end of the file and set them:

| Setting | What to put |
|---|---|
| `COMPOSE_FILE` | Leave as `compose.yaml:compose.behind-proxy.yaml`. The usual commands then use both files. |
| `COMPOSE_PROJECT_NAME` | A name for this install, different for each install on the server. Set it before the first start and never change it: the data is stored under this name. |
| `DUTYBOARD_PROXY_BIND` | The address on this server that the proxy connects to. Use the server's private network address when the proxy is on another server. |
| `DUTYBOARD_PROXY_PORT` | The port the proxy connects to, such as `8081`. Different for each install. |
| `DUTYBOARD_TRUSTED_PROXIES` | The proxy's IP address, as this server sees it. Several go on one line, separated by spaces. |

If you aren't sure of the proxy's address, start DutyBoard with your best guess, visit it through the proxy, and look for `remote_ip` in `sudo docker compose logs --tail 5 web`. Change the setting and run `sudo docker compose up -d`.

### 3. Open the port to the proxy only

Allow the install's port from the proxy's address and nothing else. With `ufw`, for example:

```bash
sudo ufw allow from 10.108.0.2 to any port 8081 proto tcp
```

A cloud provider's own firewall needs the same rule.

### 4. Start DutyBoard and add it to the proxy

Start it as in step 5 (`sudo docker compose up -d`) and create the first administrator as in step 6. In the proxy, add the web address and forward it over plain HTTP to `DUTYBOARD_PROXY_BIND` and `DUTYBOARD_PROXY_PORT`. In Nginx Proxy Manager that's a new **Proxy Host** with the scheme `http`, plus a Let's Encrypt certificate with **Force SSL** turned on on its SSL tab.

Then open `https://` and the web address. You should see the sign-in page with a padlock. Sign in, and check that the address bar still starts with `https://` afterwards. If it switches to `http://`, `DUTYBOARD_TRUSTED_PROXIES` doesn't match the proxy's address.

Run every command for an install, including [backups](#backups) and [upgrades](#upgrading), from that install's folder.

