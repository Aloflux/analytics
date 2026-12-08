# Analytics

Self-hosted, cookie-free website analytics with built-in error tracking, uptime monitoring and alerting.

A user adds a site and pastes one script tag onto it. From then on the app records pageviews, sessions, referrers and JavaScript errors, checks the site is reachable every few minutes, and emails the owner when something goes wrong.

It is closer to Plausible or Fathom than to Google Analytics: no cookies, no third-party pixels, and visitors are not tracked across days. The monitoring side borrows the useful parts of Sentry (grouped errors, regressions) and Grafana (threshold alerts, auto-refresh, annotations, a Prometheus endpoint).

## Features

| Area | What you get | Docs |
| --- | --- | --- |
| **Traffic analytics** | Visitors, pageviews, bounce rate, time on page, live visitors, top pages / referrers / countries / devices / browsers, UTM campaigns, subdomain roll-ups | [Dashboard](docs/dashboard.md) |
| **Tracking snippet** | One `<script>` tag, SPA-aware, no cookies, custom events and goals | [Tracking](docs/tracking.md) |
| **Error tracking** | Uncaught JS errors and promise rejections grouped into issues, stack traces, affected visitors, crash-free sessions, resolve / ignore with automatic regression detection | [Error tracking](docs/error-tracking.md) |
| **Uptime monitoring** | Checks every site on a schedule, response-time history, 90-day availability bars, downtime incidents, email on down / recovered | [Uptime](docs/uptime-monitoring.md) |
| **Alerts** | Grafana-style threshold rules on visitors, pageviews, errors, response time or failed checks, with email when firing and resolved | [Alerts](docs/alerts.md) |
| **Administration** | Separate super admin role (`php artisan create:super-admin`) that runs the platform, not sites: an admin overview, user management (create, edit, suspend, export, delete data or account), an activity log, a System page with health checks and app exceptions, and a Prometheus `/metrics` endpoint | [Administration](docs/administration.md) |
| **Export** | Filterable pageview table and CSV downloads for every dataset | [Dashboard](docs/dashboard.md#export) |
| **Interface** | Light / dark / system theme, collapsible sidebar, breadcrumbs, auto-refresh, mobile layout | [Dashboard](docs/dashboard.md#interface) |

## Quick start

```bash
composer setup                 # install, .env, key, migrate, npm build
composer run dev               # web server + logs + vite
php artisan schedule:work      # in another terminal: uptime checks, alerts, rollups
php artisan create:super-admin # optional: an admin account with access to the System page
```

Open the app, register, add a site and paste the snippet it shows you into that site's pages. The super admin account manages users and the platform and doesn't own sites.

```bash
composer test                  # the full PHPUnit suite
```

Production needs a cron entry for the scheduler and a working mail driver for alerts. See [Getting started](docs/getting-started.md).

## Documentation

- [Getting started](docs/getting-started.md): installation, scheduler, mail, first admin, production checklist
- [Tracking](docs/tracking.md): the snippet, SPAs, custom events, goals, subdomains, privacy
- [Dashboard & export](docs/dashboard.md): reports, periods, filters, CSV, auto-refresh, themes
- [Error tracking](docs/error-tracking.md): how JS errors are captured, grouped and resolved
- [Uptime monitoring](docs/uptime-monitoring.md): checks, incidents, notifications, safety rules
- [Alerts](docs/alerts.md): threshold rules and how they are evaluated
- [Administration](docs/administration.md): roles, super admins, admin overview, user management, activity log, System page, `/metrics` and Grafana
- [Configuration](docs/configuration.md): every environment variable
- [Architecture](docs/architecture.md): ingestion pipeline, data model, scheduled jobs, code map

## Why "Meridian"

This app's original architecture design document — the one that laid out the ingestion pipeline, two-tier storage, privacy model, and scaling path — was titled **Meridian**. It was the working codename for this design, not a dependency or component: the name doesn't appear anywhere in the code, composer dependencies, or tracker.

Confusingly, [Google Meridian](https://developers.google.com/meridian/docs/basics/meridian-introduction) is a different, unrelated open-source project: a **marketing mix model (MMM)** that estimates how much each ad channel contributed to a KPI using aggregated spend and outcome data. It's Bayesian causal inference on weekly/geo totals, not a pageview tracker, and shares nothing with this app beyond the name.

This app answers "who visited which pages." Google Meridian answers "which marketing channels caused the outcome." They could sit in the same stack later (export daily totals from here into an MMM), but they solve different problems and neither one is built on the other.
