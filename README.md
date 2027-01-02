# 🫀 Pulse

> **Website uptime monitoring** built with Laravel & Vue  
> Track websites and get instant notifications when they go down.

<p align="center">
  <img src=".github/images/dashboard.png" alt="The front page names the website that is down and shows the uptime and response times" width="900">
</p>

<details>
<summary>More screenshots</summary>

![A monitor with its uptime, the last 90 days and its response times](.github/images/monitor.png)

![The list of monitors in dark mode](.github/images/monitors-dark.png)

</details>

🎥 [Watch how to clone, configure and deploy Pulse in under 2 minutes](https://streamable.com/aigbjy)

---

## 📋 Table of Contents

- [Quick Start](#-quick-start)
  - [Docker](#-docker)
  - [Hosting](#-hosting)
  - [HTTPS](#-https)
  - [Backup and Restore](#-backup-and-restore)
- [Features](#-features)
- [Usage](#-usage)
  - [Content Validation Rules](#content-validation-rules)
  - [SSL Certificate Monitoring](#-ssl-certificate-monitoring)
- [Configuration](#️-configuration)
  - [Telegram Notifications](#-telegram-notifications)
  - [Registration Control](#-registration-control)
  - [IP Banning](#-ip-banning)
- [Artisan Commands](#-artisan-commands)
- [Tech Stack](#-tech-stack)
- [Development](#-development)
  - [Running Tests](#running-tests)
  - [Code Quality](#code-quality)
  - [Frontend Development](#frontend-development)
- [License](#-license)
- [Disclaimer](#️-disclaimer)
- [Support](#-support)

---

## 🚀 Quick Start

### 🐳 Docker

**Install**

```bash
git clone https://github.com/alecscodes/pulse.git && cd pulse
cp .env.example .env
sed -i "s|^APP_KEY=$|APP_KEY=base64:$(openssl rand -base64 32)|" .env
docker compose build
docker compose run --rm app php artisan migrate --force
docker compose up -d --wait
docker compose exec app php artisan optimize
```

The app runs on port 80 of every IPv4 address of the server. To change that, set `APP_PORT` and `APP_ADDRESS` in `.env`. To cap memory per container, set `APP_MEMORY_LIMIT` (e.g. `1g`).

**Update**

```bash
git pull
docker compose build
docker compose run --rm app php artisan migrate --force
docker compose up -d --wait
docker compose exec app php artisan optimize
```

Your data is kept in a Docker volume, so updates never delete it. Make a [backup](#-backup-and-restore) first anyway.

Updating from a version before 2027? Read [what changes](#what-changes-when-updating-from-2026).

Update not showing up? Rebuild with `docker compose build --no-cache`.

### 🖥 Hosting

**Install**

1. Clone the project outside the public web folder (e.g. not inside `public_html` or `/var/www/html`) and set it up:

   ```bash
   git clone https://github.com/alecscodes/pulse.git ~/pulse && cd ~/pulse
   composer install --no-dev --optimize-autoloader
   cp .env.example .env && php artisan key:generate
   npm ci
   npm run build
   php artisan migrate --force
   php artisan optimize
   chmod -R 775 storage bootstrap/cache
   ```

2. Point your domain's document root to `~/pulse/public` (cPanel: Domains; nginx: `root`; Apache: `DocumentRoot`).
3. Add this cron job (`crontab -e`, or Cron Jobs in cPanel):

   ```
   * * * * * cd ~/pulse && php artisan schedule:run >> /dev/null 2>&1
   ```

**Update**

```bash
git pull
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize
php artisan reload
```

Something broken after an update? Run `php artisan optimize:clear`, then `php artisan optimize`.

### 🔐 HTTPS

Pulse itself answers over plain HTTP. On a server that others can reach, put a reverse proxy with HTTPS in front of it, such as Caddy, nginx, Traefik or Cloudflare. With Caddy on the same server, and `APP_ADDRESS=127.0.0.1` and `APP_PORT=8080` in `.env`, this is the whole configuration:

```
pulse.example.com {
    reverse_proxy 127.0.0.1:8080
}
```

Set `APP_URL` to the public address (`https://pulse.example.com`): links in password reset emails use it. Proxies on the same server, in a private network or at Cloudflare are trusted on their own, and the login cookie is then sent over HTTPS only. For any other proxy, set [`TRUSTED_PROXIES`](#-ip-banning).

### 💾 Backup and Restore

Keep both parts of a backup together: the data, and `.env`. Without its `APP_KEY`, the Telegram token and two-factor logins cannot be read.

**Docker**

```bash
mkdir backup \
  && docker compose stop \
  && docker compose cp app:/app/storage/app/. backup/data \
  && cp .env backup/.env
docker compose start
```

Monitoring pauses for a few seconds. Move the `backup` folder to another computer, and keep it private: it holds all your data and the key to it.

To restore, on the same server or on a new one where the project is cloned:

```bash
cp backup/.env .env
docker compose build
docker compose down
docker volume rm -f pulse_storage
docker compose create
docker compose cp backup/data/. app:/app/storage/app
docker compose run --rm app php artisan migrate --force
docker compose up -d --wait
docker compose exec app php artisan optimize
```

This replaces the current data. The volume is called `<folder>_storage`, so change `pulse_storage` if the project is in another folder.

**Hosting**: stop the cron job, copy `.env` and `database/database.sqlite` (or dump your MySQL or PostgreSQL database), then start the cron job again. To restore, put both back and run `php artisan migrate --force`.

### What Changes When Updating from 2026

- **Administrators:** the oldest account becomes the administrator. Other accounts keep their monitors, but no longer see the logs and the monitoring, registration and banned IP settings. Use `php artisan user:admin` to change this.
- **Reverse proxies:** a proxy with a public address, other than Cloudflare, has to be in [`TRUSTED_PROXIES`](#-ip-banning). Otherwise all visitors share its address, and are banned together.
- **Address:** links in password reset emails now lead to `APP_URL`, so set it to the address you open Pulse at. Docker answers on IPv4 only, because it hides the address of IPv6 visitors. A reverse proxy in front of it can still offer IPv6.
- **Expiry messages:** domains and certificates arrive in one message in the morning instead of at night.
- **Docker:** Pulse no longer runs as root. The data of the old version is handed over on its own, at the first start.

## ✨ Features

- 🔄 **Multi-site monitoring** with custom check intervals
- 🌐 **HTTP/HTTPS support** with custom headers & query parameters
- 🔒 **SSL certificate monitoring** - validity, hostname and expiration, checked daily
- 🌍 **Domain expiration monitoring** - read from the registry over RDAP, with WHOIS as fallback
- ☀️ **One morning summary** for expiring domains and certificates, never at night
- ✅ **Content validation** to ensure your site returns expected content
- 📱 **Telegram notifications** at any hour when sites go down and recover
- 📊 **Dashboard & analytics** to track uptime and response time
- 🔐 **Two-factor authentication** for enhanced security
- 🌙 **Dark mode** for comfortable monitoring
- 📱 **Mobile-first responsive design** - monitor from anywhere

---

## 📖 Usage

Getting started with monitoring:

1. Navigate to **Monitors → Create Monitor**
2. Enter your website URL, name, and desired check interval
3. Optionally configure:
   - Custom headers
   - Query parameters
   - Content validation rules
4. Monitors run automatically every minute via the Laravel scheduler

### Content Validation Rules

Configure validation to ensure your site returns expected content:

- **Title validation**: Must match exactly (e.g., setting "Welcome to My Site" will only pass if the page title is exactly "Welcome to My Site")
- **Content validation**: Must include the phrase (e.g., setting "Welcome to our website" will pass if the page content contains this phrase anywhere, like "Welcome to our website for all visitors" or "You are welcome to our website anytime")

You can set either validation type independently, or both together. When both are set, both conditions must pass. Only the first 5 MB of a page are searched.

The content of addresses on the local network is only checked for administrators. For other accounts, such a monitor only tells whether the address answers.

### 🔒 SSL Certificate Monitoring

Pulse checks the certificate of every HTTPS monitor daily:

- Tells apart an expired certificate, an invalid one (wrong host, untrusted issuer) and a server that did not answer
- Shows the issuer and the expiration date on the monitor page
- Adds certificates that expire soon to the [morning summary](#-telegram-notifications)

**Manual check:**

```bash
php artisan ssl:check
```

### 🌍 Domain Expiration Monitoring

Pulse looks up the expiration date of every monitored domain daily:

- Asks the registry over RDAP, then over WHOIS (outgoing port 43) when RDAP has no date
- Finds the registered domain on its own (`shop.example.co.uk` → `example.co.uk`)
- Keeps the last known date when a lookup fails
- Knows that `.it` domains renew on their expiration date, although the registry keeps showing the old one for 15 days
- Some registries, such as `.de` and `.eu`, do not publish the date: enter it in the monitor form to be reminded anyway

**Manual check:**

```bash
php artisan domain:check                 # Update all monitors
php artisan domain:lookup example.com    # Show what the registry answers, without saving
```

---

## ⚙️ Configuration

### 📱 Telegram Notifications

Set up Telegram notifications to receive instant alerts:

1. Create a bot via [@BotFather](https://t.me/BotFather) on Telegram
2. Get your bot token and chat ID
3. Navigate to **Settings → Monitoring** in the dashboard
4. Enter your bot credentials, then choose the hour and timezone of the daily summary

**What arrives and when:**

- **Down, still down (every 10 minutes) and recovered**: right away, day and night
- **Domains and SSL certificates**: one message a day, at 09:00 by default, only when something reaches 30, 14, 7, 3, 1 or 0 days left. Expired ones are repeated daily

The timezone is taken from the browser of the first administrator who logs in, until you choose one.

### 👥 Registration Control

- Registration is **automatically enabled** for the first user
- Registration is **automatically disabled** after the first user is created
- Everyone who creates an account has to accept the [license](LICENSE) and the [disclaimer](DISCLAIMER.md)
- Manual control available via **Settings → Registration**
- The first account is the **administrator**. Only administrators see the logs and the monitoring, registration and banned IP settings

```bash
php artisan user:admin user@example.com             # Make an account administrator
php artisan user:admin user@example.com --revoke    # Take the rights away
```

### 🚫 IP Banning

Pulse automatically bans IPs for suspicious activity:

**Automatic bans triggered by:**

- 2 failed login attempts within an hour (a successful login resets the count)
- Asking for addresses that only scanners look for (e.g., `/wp-admin`, `/.env`)

Logged in users and addresses on the local network are never banned for a missing page, and neither is a visitor whose browser was sent there by another website. IPv6 visitors are banned by network (`/64`).

**Behind a reverse proxy:** private networks and Cloudflare are trusted automatically. For any other proxy, set its address in `.env`, otherwise all visitors share the proxy's IP:

```bash
TRUSTED_PROXIES=203.0.113.10,198.51.100.0/24
```

Bans expire after 90 days (`ip:unban --expired` runs daily).

**Unban commands:**

```bash
# Unban a specific IP
php artisan ip:unban 192.168.1.100

# Unban all IPs
php artisan ip:unban --all
```

### 📋 Log Retention

Pulse automatically cleans up old logs daily. Critical logs are kept for 365 days, while debug logs are kept for 7 days. Retention periods are configurable per log level via settings.

```bash
php artisan logs:cleanup              # Clean up old logs
php artisan logs:cleanup --dry-run    # Preview what would be deleted
```

### 📊 Monitor History Retention

History older than 30 days is deleted daily. SQLite disk space is reclaimed weekly.

```bash
php artisan monitor-history:cleanup --vacuum
```

---

## 🔧 Artisan Commands

Pulse includes several helpful Artisan commands:

| Command | Description |
|---------|-------------|
| `php artisan ip:unban <ip>` | Unban a specific IP address |
| `php artisan ip:unban --all` | Unban all banned IP addresses |
| `php artisan ip:unban --expired` | Unban IPs banned more than 90 days ago |
| `php artisan monitors:check` | Manually trigger monitor checks |
| `php artisan ssl:check` | Manually check SSL certificates for all active HTTPS monitors (runs automatically daily) |
| `php artisan domain:check` | Manually check domain expiration for all active monitors (runs automatically daily) |
| `php artisan domain:lookup <domain>` | Show the expiration date the registry publishes, without saving it |
| `php artisan notifications:digest --force` | Send the summary of expiring domains and certificates now |
| `php artisan user:admin <email>` | Make an account administrator (`--revoke` takes the rights away) |
| `php artisan logs:cleanup` | Clean up old logs based on configurable retention periods (runs automatically daily) |
| `php artisan logs:cleanup --dry-run` | Preview what logs would be deleted without actually deleting them |
| `php artisan monitor-history:cleanup` | Delete old monitor history (daily, 30 days retention) |
| `php artisan monitor-history:cleanup --vacuum` | Delete and reclaim SQLite disk space (weekly) |

---

## 🛠 Tech Stack

| Category | Technology |
|----------|-----------|
| **Backend** | Laravel 13 · PHP 8.4+ |
| **Frontend** | Vue 3 · Inertia v3 · Tailwind CSS v4 |
| **Database** | SQLite (MySQL/PostgreSQL supported) |
| **Deployment** | Docker · Hosting |
| **Testing** | Pest PHP v4 |
| **Code Quality** | Larastan (PHPStan) · Laravel Pint · ESLint · Prettier |

---

## 🧪 Development

For local development:

```bash
git clone https://github.com/alecscodes/pulse.git
cd pulse
composer install && npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite && php artisan migrate
npm run build && composer run dev
```

Visit `http://localhost:8000` to access the application.

---

### Running Tests

```bash
php artisan test                                                        # Run all tests
npx playwright install chromium && vendor/bin/pest tests/Browser        # Run the browser tests
```

### Code Quality

```bash
vendor/bin/pint           # Format code with Laravel Pint
composer run analyze      # Run static analysis (PHPStan)
npm run lint              # Lint and fix JavaScript/TypeScript/Vue code (ESLint)
npm run format            # Format frontend code (Prettier)
npm run format:check      # Check frontend code formatting (Prettier)
```

### Frontend Development

```bash
npm run dev              # Start Vite dev server with hot reload
npm run build            # Build for production
```

---

## 📄 License

Anyone may use, change and share this project free of charge, at home or at work. **Nobody may sell it** or charge money for it, including paid hosting or support: [MIT License with the Commons Clause](LICENSE).

---

## ⚠️ Disclaimer

Pulse is provided **"as is"**, without warranty of any kind. You use it at your own risk, and the authors are not liable for any loss or damage, to the maximum extent permitted by law. For critical services, always keep a second monitoring system.

By installing or running it, you confirm that you have read and accept the [disclaimer](DISCLAIMER.md), which lists [everything that runs](DISCLAIMER.md#what-runs-when-you-use-pulse), and the license, and that you have checked the code yourself. If you do not agree, do not use it.

---

## 💬 Support

Need help? Found a bug? Have a feature request?

- 🐛 [Report an issue](https://github.com/alecscodes/pulse/issues)
- 💡 [Request a feature](https://github.com/alecscodes/pulse/issues/new)

---

<div align="center">

**Made with ❤️ for reliable uptime monitoring**

</div>
