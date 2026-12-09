# Getting started

This guide gets Lookvale running locally, then adds your first site.

## Requirements

- PHP 8.2+ with cURL; the `intl` extension is recommended (without it, countries show as ISO codes)
- Composer, Node.js 20+
- SQLite (default), MySQL/MariaDB or PostgreSQL

## Local setup

```bash
composer setup            # composer install, copy .env, key:generate, migrate, npm install + build
composer run dev          # php artisan serve + log tail + vite dev server
```

Or step by step: copy `.env.example` to `.env`, then `php artisan key:generate`, `php artisan migrate`, `npm install && npm run dev`.

`php artisan db:seed` creates a test user (`test@example.com` / `password`).

## Run the scheduler

Uptime checks, alert evaluation, nightly rollups and pruning all run from Laravel's scheduler. Without it, the uptime and alert pages stay empty and the System page reports **Scheduler: Never ran**.

```bash
php artisan schedule:work                       # local, keeps running in the foreground
```

In production, add one cron entry:

```cron
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

See [Architecture → Scheduled work](architecture.md#scheduled-work) for the full list.

## Configure mail

Downtime emails and alert notifications go through Laravel's mailer. The default `MAIL_MAILER=log` writes them to `storage/logs/laravel.log`, which is fine for development. Set real SMTP (or SES, Postmark, Resend…) credentials before relying on alerts in production:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=…
MAIL_PASSWORD=…
MAIL_FROM_ADDRESS="alerts@your-domain.com"
```

## Create a super admin

```bash
php artisan create:super-admin
```

It prompts for an email address, name and password. If the email already has an account, that account is promoted instead. A super admin runs the platform (accounts, activity log, system health) and doesn't own or open sites; use a regular account for your own sites. Details: [Administration](administration.md#roles).

## Add your first site

1. Log in, open **Add site**, and enter a name, the domain (`example.com` or `blog.example.com`; a pasted URL is fine) and a timezone.
2. Copy the snippet from the site dashboard and paste it before `</body>` on every page:

   ```html
   <script defer src="https://your-analytics-host/tracker.js" data-site="example.com"></script>
   ```

3. Visit the site. The pageview shows up on the dashboard straight away, and the first uptime check runs within a minute (if the scheduler is running).

## Production checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, a real `APP_URL` (used in the snippet and in alert emails)
- [ ] Cron entry for `schedule:run`
- [ ] A real mail driver
- [ ] `php artisan migrate --force` on every deploy
- [ ] `npm run build` (the app uses Vite assets)
- [ ] Optionally `ANALYTICS_STRICT_ORIGIN=true` to drop hits that arrive without an `Origin` header
- [ ] Optionally `ANALYTICS_METRICS_TOKEN` if you want to scrape `/metrics` with Prometheus
- [ ] Keep `ANALYTICS_UPTIME_ALLOW_PRIVATE=false` (see [Uptime → Safety](uptime-monitoring.md#safety))
- [ ] Behind Cloudflare, country comes from `CF-IPCountry` for free; otherwise `ANALYTICS_GEOIP_DRIVER=http` looks it up
