# Uptime monitoring

Every site is checked automatically from the moment it is added. You don't need to install anything on the site itself.

## How checks work

1. Every minute the scheduler runs `php artisan monitor:uptime`, which picks the sites whose last check is older than `ANALYTICS_UPTIME_INTERVAL` (default **5 minutes**).
2. Each site's URL is requested with `GET`, 20 sites at a time in parallel. By default that's `https://<domain>`; you can set a custom path such as `/health`. Under **Settings → Monitoring → Also check these pages** you can add up to 10 more paths or URLs on the site's domain (for example `/checkout` or `/api/health`), which are requested in the same run.
3. The site is **up** if every URL answers with a status below 400 within `ANALYTICS_UPTIME_TIMEOUT` seconds (default 10). Up to 5 redirects are followed.
4. A failed check is **retried once** after `ANALYTICS_UPTIME_RETRY_DELAY_MS` (1.5 s) before the site is marked down, so a single dropped connection doesn't trigger an alert. When a failed check got a response, the first 1,000 characters of what the page said are kept too (an HTML page's title and text, or a JSON body as-is). They appear under **What the page said** on the incident and in the downtime email. A production 500 page usually just says “Server Error”; for the actual exception, set up [server errors](error-tracking.md#server-errors). When a site has several URLs, the stored reason names the one that failed, e.g. `HTTP 500 Internal Server Error on https://example.com/checkout`.
5. Every result is stored with its status code, response time and, on failure, a readable reason: `HTTP 503 Service Unavailable`, `Timed out`, `DNS lookup failed`, `TLS/SSL error`, `Connection refused`.

Run a check by hand:

```bash
php artisan monitor:uptime            # all sites that are due
php artisan monitor:uptime --site=12  # one site, due or not
```

Or press **Check now** on the Uptime page (limited to 6 per minute).

## Incidents and notifications

| Transition | What happens |
| --- | --- |
| up → down | An **incident** opens with its cause. The owner gets a "🔴 example.com is down" email. |
| down → down | Nothing new: the open incident continues and no repeat email is sent. |
| down → up | The incident closes. The owner gets a "✅ example.com is back up" email with the downtime duration. |

Emails go to the site owner's account address. Turn them off under **Settings → Monitoring → Email me on downtime**. For extra conditions, such as slow responses or several failed checks in an hour, use [alert rules](alerts.md).

## The Uptime page

- **Status badge**: Operational, Down, Paused or Waiting for first check, with the checked URL, the interval and when the last check ran
- **Availability**: uptime % over 24 hours, 7, 30 and 90 days (green ≥ 99.9 %, amber ≥ 98 %, red below), plus average response time over 24 hours
- **Last 90 days**: one bar per day. Hover a bar for that day's uptime and failed-check count.
- **Response time, last 24 hours**: every check as a line chart. Periods of downtime are **shaded red**, in the style of Grafana's region annotations.
- **Incidents**: cause, start and end time, duration, and whether it's still ongoing
- **Check now** and **Auto-refresh** buttons

The site dashboard shows a compact Uptime health card, and the sidebar's site switcher shows a red dot next to any site that is currently down.

## Settings

**Site → Settings → Monitoring**:

| Setting | Default |
| --- | --- |
| Uptime monitoring | On |
| URL to check | `https://<domain>`. Must be on the site's domain or one of its subdomains. |
| Email me on downtime | On |

## Safety

Site domains are entered by users, so the checker is protected against being used to probe internal networks (server-side request forgery):

- Only `http` and `https` URLs are requested.
- A custom URL must belong to the site's own domain.
- Before every request, and on every redirect, the host is resolved, and the request is refused if it points at a private, loopback, link-local or reserved address (for example `127.0.0.1`, `10.0.0.0/8` or `169.254.169.254`). The check is then recorded as down with that reason.

`ANALYTICS_UPTIME_ALLOW_PRIVATE=true` lifts the address restriction. Use it only for local development, when you want to monitor something on `localhost`.

## Retention

Individual checks older than `ANALYTICS_UPTIME_RETENTION_DAYS` (90) are pruned nightly. Incidents are kept.
