# 🫀 Pulse

> **Website uptime monitoring** built with Laravel & Vue  
> Track websites and get instant notifications when they go down.
---

## 🎥 Deploy Demo

<p align="center">
  <a href="https://streamable.com/aigbjy" target="_blank">
    <img
      src="https://cdn-cf-east.streamable.com/image/aigbjy.jpg?Expires=1763553176117&Key-Pair-Id=APKAIEYUVEN4EVB2OKEQ&Signature=XhqhbWeIdJJrMLrpKOYXePrjqR4aeruj5HePbtqHi-UZeE1QZDOA8woljhzLZb-WZoL7eVfhg3xEHtNT4QaVbDaxDybIf6u4dPiFHu3J6eb32C~Ug2lW1nK9wYKtbRAcZ6jjW2rQP3fmDgO0RfCYbL1beOJlJjmvqdhDdYqa1yuC1wU9khDv~iRFZgwpwUJo04SweQaKYgEalEsety0TAwjxLTGKIk8lKlKR9RY2Vc0ng0FzvMfYmqSmMMbyd6Uj2LM5oThTVyG6l8ywXkVmV0U6AoEyWLphloEuxx-Cnp7ToMP1a1Y4OMOLRRiE0ig98vJTLdvE1tiaHA5oYenhZQ__"
      alt="Pulse Deploy Demo"
      style="width:100%;max-width:900px;border-radius:16px;box-shadow:0 4px 12px rgba(0,0,0,0.15);cursor:pointer;"
    >
  </a>
</p>

<p align="center">
  <em>Watch how to clone, configure, and deploy <b>Pulse</b> in under 2 minutes.</em><br>
  <a href="https://streamable.com/aigbjy" target="_blank">▶️ Watch on Streamable</a>
</p>

---

## 📋 Table of Contents

- [Quick Start](#-quick-start)
  - [Docker](#-docker)
  - [Hosting](#-hosting)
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

The app runs on port 80. To use another port, set `APP_PORT` in `.env`. To cap memory per container, set `APP_MEMORY_LIMIT` (e.g. `1g`).

**Update**

```bash
git pull
docker compose build
docker compose run --rm app php artisan migrate --force
docker compose up -d --wait
docker compose exec app php artisan optimize
```

Your data (database and uploaded files) is kept in a Docker volume, so updates never delete it.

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

You can set either validation type independently, or both together. When both are set, both conditions must pass.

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

Logged in users and addresses on the local network are never banned for a missing page.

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
php artisan test          # Run all tests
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

By installing or running it, you confirm that you have read and accept the [disclaimer](DISCLAIMER.md) and the license, and that you have checked the code yourself. If you do not agree, do not use it.

---

## 💬 Support

Need help? Found a bug? Have a feature request?

- 🐛 [Report an issue](https://github.com/alecscodes/pulse/issues)
- 💡 [Request a feature](https://github.com/alecscodes/pulse/issues/new)

---

<div align="center">

**Made with ❤️ for reliable uptime monitoring**

</div>
