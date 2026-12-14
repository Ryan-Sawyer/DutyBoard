# Install guide

How to install DutyBoard on a server your agency controls, keep it running, and upgrade it. Written for an agency's IT person: you'll need to be comfortable typing commands on a Linux server, and nothing more. Each install serves one agency ([decision 0003](decisions/0003-one-install-per-agency.md)).

DutyBoard runs as four containers from one compose file:

| Container | What it does |
|---|---|
| `web` | Caddy. The only one reachable from outside. Gets and renews the HTTPS certificate by itself |
| `app` | The DutyBoard app (PHP-FPM). Applies database changes each time it starts |
| `worker` | Background jobs, such as sending texts |
| `postgres` | The database. Never reachable from outside the server |

> To try DutyBoard on your own computer with sample data instead, follow [Try it locally](../README.md#try-it-locally). This guide is for a real install.

## What you need

- **A Linux server** with a 64-bit Intel/AMD or ARM processor, 2 GB of memory and 20 GB of disk. Ubuntu 24.04 LTS or Debian 12 are good choices. A small cloud server or a virtual machine at the station both work.
- **Docker Engine with the Compose plugin.** Follow Docker's own steps for your system: [Install Docker Engine](https://docs.docker.com/engine/install/). Check it with `docker compose version`.
- **A web address** for DutyBoard, such as `dutyboard.example.org`, and access to its DNS settings.
- **Ports 80 and 443 open** from the internet to the server. Caddy needs both to get the HTTPS certificate from Let's Encrypt, and staff use 443.
- **A DutyBoard version number**, such as `0.1.0`. The [releases page](https://github.com/Ryan-Sawyer/DutyBoard/releases) lists them. Use the newest one that isn't marked as a pre-release.

A server that staff reach only inside your network, with no way in from the internet, isn't supported yet, because the certificate needs Let's Encrypt to reach it. If you need that, open an issue.

## 1. Point the web address at the server

In your DNS settings, add an **A record** for the web address with the server's public IPv4 address (and an **AAAA record** if it has IPv6). Check it from any computer:

```bash
nslookup dutyboard.example.org
```

It should show the server's address before you go on. DNS changes can take a while to appear.

## 2. Open the firewall

If the server runs a firewall, allow ports 80 and 443. On Ubuntu with `ufw`:

```bash
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow 443/udp
```

Keep SSH (port 22) open too, or you'll lock yourself out. A cloud provider may have its own firewall settings in its control panel; open the same ports there.

## 3. Download the compose file and settings

Make a folder for DutyBoard and download the two files for your version. Replace `0.1.0` with the version you picked.

```bash
sudo mkdir -p /opt/dutyboard
cd /opt/dutyboard
VERSION=0.1.0
sudo curl -fsSL -o compose.yaml "https://raw.githubusercontent.com/Ryan-Sawyer/DutyBoard/v$VERSION/deploy/compose.yaml"
sudo curl -fsSL -o .env "https://raw.githubusercontent.com/Ryan-Sawyer/DutyBoard/v$VERSION/deploy/.env.example"
sudo chmod 600 .env
```

`.env` holds your settings, including the encryption key and the database password. Only administrators of the server should be able to read it.

## 4. Fill in the settings

Open `.env` in an editor, for example `sudo nano .env`, and set:

- `DUTYBOARD_VERSION`: the version you downloaded, such as `0.1.0`.
- `DUTYBOARD_DOMAIN`: the web address, without `https://`.

Then make the encryption key and the database password. These two commands write them straight into `.env`:

```bash
sudo sed -i "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env
sudo sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 24)|" .env
```

Check that every line has a value:

```bash
sudo grep -E '^(DUTYBOARD_VERSION|DUTYBOARD_DOMAIN|APP_KEY|DB_PASSWORD)=' .env
```

**Keep a copy of `.env` somewhere safe and private**, such as your agency's password manager. Without `APP_KEY`, encrypted data in a backup can't be read. Don't change `APP_KEY` or `DB_PASSWORD` after the first start.

## 5. Start DutyBoard

```bash
sudo docker compose up -d
```

The first start downloads the images and sets up the database, which takes a few minutes. Watch it with:

```bash
sudo docker compose logs -f web app
```

You're ready when the app shows `ready to handle connections` and the web server shows `certificate obtained successfully` for your web address. Press Ctrl+C to stop watching; DutyBoard keeps running.

Open `https://` and your web address in a browser. You should see the DutyBoard sign-in page with a padlock in the address bar.

## 6. Create the first administrator

There's no sign-up page, so make the first account from the server:

```bash
sudo docker compose exec app php artisan dutyboard:create-admin
```

It asks for a full name, a username, a certification, and a password (at least 12 characters, with letters and numbers). Sign in with that username and password, then:

1. Open **Account** and turn on two-step sign-in. Administrators can see everyone's details, so this account matters most.
2. Follow the [administrator guide](ADMIN-GUIDE.md) to add units, the truck check checklist, and people. Add at least one more administrator, so you're never locked out if one person loses their phone.

You only run `dutyboard:create-admin` once. Everyone else is added from the People screen.

## Everyday commands

Run these from `/opt/dutyboard`.

| To… | Run |
|---|---|
| See whether everything is running | `sudo docker compose ps` |
| See recent messages from the app | `sudo docker compose logs --tail 100 app` |
| Restart everything | `sudo docker compose restart` |
| Stop DutyBoard | `sudo docker compose down` (your data stays) |
| Start it again | `sudo docker compose up -d` |

The containers start again by themselves after the server reboots. Never run `docker compose down -v`: the `-v` deletes the database.

## Backups

Automated daily backups and a tested restore procedure are on the [roadmap](ROADMAP.md) (A14). Until then, make a copy of the database by hand, and before every upgrade:

```bash
cd /opt/dutyboard
sudo docker compose exec -T postgres pg_dump -U dutyboard -Fc dutyboard | sudo tee "dutyboard-$(date +%F).dump" > /dev/null
```

Copy the `.dump` file somewhere off the server. Keep it with your copy of `.env`: the backup is only useful together with the `APP_KEY` from the same install.

## Upgrading

1. Read the release notes for every version between yours and the new one, on the [releases page](https://github.com/Ryan-Sawyer/DutyBoard/releases). They say if anything needs doing by hand.
2. Back up the database (above).
3. Download the new version's compose file, since it may have changed. Keep your `.env`.
   ```bash
   cd /opt/dutyboard
   VERSION=0.2.0
   sudo curl -fsSL -o compose.yaml "https://raw.githubusercontent.com/Ryan-Sawyer/DutyBoard/v$VERSION/deploy/compose.yaml"
   ```
4. Set `DUTYBOARD_VERSION` in `.env` to the new version, and compare `.env` with the new version's [.env.example](../deploy/.env.example) for any new settings.
5. Download the new images and start them:
   ```bash
   sudo docker compose pull
   sudo docker compose up -d
   ```

The app applies database changes when it starts. Staff may see an error page for a minute while it does.

## When something goes wrong

**The browser says the site can't be reached, or shows a certificate warning.** Check the web server's messages with `sudo docker compose logs web`. Most often the web address doesn't point at this server yet (step 1), or port 80 or 443 is blocked (step 2). Caddy keeps trying, so once you fix it, the certificate arrives within a few minutes.

**`APP_KEY is empty`.** The app stopped because `.env` has no encryption key. Run the `APP_KEY` command in step 4, then `sudo docker compose up -d`.

**`Set DUTYBOARD_VERSION in .env`** (or `DUTYBOARD_DOMAIN`, or `DB_PASSWORD`). That setting is empty in `.env`. Fill it in (step 4) and start again.

**The app keeps saying `Waiting for the database...`.** Check the database's messages with `sudo docker compose logs postgres`. Every fifth try, the app also prints the error it got.

**Something else.** Look at `sudo docker compose logs` for the error, and open an issue with what you see. Remove passwords, keys, names, and anything else private from logs before you share them, and never post patient information.

## Trying the production setup without a web address

On a test machine, set `DUTYBOARD_DOMAIN=localhost` in `.env`. Caddy makes a certificate of its own instead of asking Let's Encrypt, so your browser shows a warning you'll have to accept. Don't use this for a real install.
