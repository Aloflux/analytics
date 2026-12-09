# Architecture

Laravel 12, Blade + Alpine.js + Tailwind CSS (Vite), Chart.js for charts. SQLite by default; MySQL and PostgreSQL also work.

## Ingestion

```
Visitor loads a tracked page
        │
        ▼
public/tracker.js ──POST /api/collect────────► CollectController ──► RecordHit ──────────► events
        ├────────POST /api/collect/duration──►                    ──► UpdateHitDuration ─► events.duration_seconds
        ├────────POST /api/collect/event─────►                    ──► RecordCustomEvent ─► custom_events
        ├────────POST /api/collect/error─────►                    ──► RecordError ───────► error_groups + error_events
        └────────POST /api/collect/vitals────►                    ──► RecordWebVitals ───► web_vitals
```

- The endpoints are public, CORS-open and rate limited (`analytics-ingest`).
- `CollectController` resolves the target site(s) from the `Origin` host via `CollectSiteCache`. One host can feed a subdomain site and its opted-in parent at the same time.
- Jobs run with `dispatchSync`, so the row exists before the `204` is returned and no queue worker is needed.
- `RecordHit` drops crawlers, builds the daily-rotating visitor hash (`VisitorIdentity`), de-duplicates refreshes, resolves the session, parses the user agent and resolves the country.
- `RecordError` uses the same identity, fingerprints the error (`ErrorGroup::fingerprint`), upserts the issue with `createOrFirst`, records first / last / regressed-in release, reopens resolved issues, applies the per-site rate cap, and posts new and regressed issues to the site's channels (`ChannelNotifier`, after the response is sent).
- `RecordWebVitals` drops crawlers and stores one rated row per metric; nothing identifying the visitor is kept.

## Reading

`StatsRepository` is the only read path for traffic. Days before today come from the `daily_stats` / `stat_breakdowns` rollups, and today is counted live from `events` and merged in. Filtered views read `events` directly. `GoalStats` handles goals and custom events. `ReportWindow` turns the `range` / `from` / `to` / filter query string into dates and URLs.

Monitoring reads go through `UptimeStats` (availability, response series, daily bars) and the controllers' own aggregate queries for errors.

## Monitoring

```
scheduler (every minute)
   ├── monitor:uptime ─► UptimeMonitor ─► uptime_checks, uptime_incidents, sites.uptime_status ─► SiteDown / SiteRecovered mail
   │                                                                                            └► ChannelNotifier (uptime.down / uptime.up)
   └── monitor:alerts ─► AlertEvaluator ─► alert_rules.state ─► AlertStateChanged mail
                                         ├► ChannelNotifier (alert.firing / alert.resolved)
                                         └► scheduler heartbeat (cache)

Mail goes to Site::alertRecipients(): the owner and editors. ChannelNotifier posts to the site's
Slack / Discord / webhook channels subscribed to the event and records the result on the channel.

any reported exception ─► bootstrap/app.php report() ─► ExceptionRecorder ─► system_exceptions
```

## Data model

| Table | Role |
| --- | --- |
| `users` | Dashboard accounts; `is_super_admin`, `suspended_at` / `suspension_reason`, `last_login_at` |
| `sites` | Tracked properties: domain, timezone, subdomain mode, monitoring toggles, uptime URL and current status |
| `events` | One row per pageview (with `release` when the snippet sets it) |
| `daily_stats` | Per-site, per-day totals (rollup) |
| `stat_breakdowns` | Per-site, per-day, per-dimension rows (rollup) |
| `custom_events` | `analytics.track()` / `data-analytics-event` events |
| `goals` | Event or page conversion goals |
| `error_groups` | JS error issues: fingerprint, type, message, source, status, counts |
| `error_events` | Individual JS error occurrences with stack, page, user agent details, release and breadcrumbs |
| `uptime_checks` | One row per check: up/down, status code, response time, error |
| `uptime_incidents` | Downtime periods with cause, start and end |
| `alert_rules` | Threshold rules with their current state and last value |
| `web_vitals` | One row per Web Vitals metric per page load: page, value, rating, device, release |
| `notification_channels` | Slack / Discord / webhook destinations per site; URL encrypted, events subscribed, last delivery result |
| `site_members` | Viewers and editors of a site besides its owner |
| `system_exceptions` | This app's own exceptions, grouped |
| `admin_activities` | Audit trail of super-admin actions on user accounts |

## Scheduled work

Defined in `routes/console.php`. Run `php artisan schedule:work` locally, or the `schedule:run` cron entry in production.

| When | What |
| --- | --- |
| Every minute | `monitor:uptime`: check sites that are due |
| Every minute | `monitor:alerts`: evaluate alert rules and write the scheduler heartbeat |
| 00:10 | `analytics:aggregate`: roll unaggregated past days into `daily_stats` / `stat_breakdowns` (backfill one day with `php artisan analytics:aggregate 2026-08-22`) |
| 01:00 | Prune raw events and custom events past `ANALYTICS_RAW_EVENT_RETENTION_DAYS` (if > 0) |
| 01:30 | Prune uptime checks and JS error occurrences past their retention windows |

## Console commands

| Command | Purpose |
| --- | --- |
| `create:super-admin` | Create, promote or revoke a super admin ([details](administration.md#super-admins)) |
| `monitor:uptime [--site=ID]` | Run uptime checks now |
| `monitor:alerts` | Evaluate alert rules now |
| `analytics:aggregate [date]` | Build rollups |

## Code map

```
public/tracker.js                                  snippet: pageviews, durations, events, errors
app/Http/Controllers/Api/CollectController.php     ingestion endpoints
app/Jobs/                                          RecordHit, UpdateHitDuration, RecordCustomEvent, RecordError
app/Services/Analytics/                            VisitorIdentity, StatsRepository, GoalStats, ReportWindow, GeoIP
app/Services/Monitoring/                           UptimeMonitor, UptimeStats, AlertEvaluator, ExceptionRecorder, SystemHealth
app/Http/Controllers/                              Site*, SiteError*, SiteUptime*, SiteAlert*, System*, Metrics*
app/Http/Controllers/Admin/                        super admin: Home (overview), User (accounts), Activity (audit log)
app/Http/Middleware/                              SignOutSuspendedUsers, KeepSuperAdminsOutOfSites
app/Console/Commands/                              AggregateDailyStats, CheckUptime, EvaluateAlerts, CreateSuperAdmin
app/Notifications/                                 SiteDown, SiteRecovered, AlertStateChanged
resources/css/app.css                              design tokens (light/dark) and component classes
resources/views/components/                        Blade UI kit: card, button, chart, breakdown, traffic-filters, …
tests/Feature/                                     feature tests for every area
```

## Front end

- Colours are CSS variables (RGB triplets) in `resources/css/app.css`, with a `:root.dark` override, mapped to Tailwind names (`canvas`, `surface`, `line`, `ink`, `accent`, `danger`, `success`, `warning`). Components use only these names, so dark mode needs no `dark:` variants.
- Shared classes: `.card`, `.btn` + `.btn-primary|secondary|ghost|danger`, `.input`, `.chip`, `.eyebrow`, `.code-block`.
- `x-chart` wraps Chart.js. It reads theme colours from the CSS variables, re-colours on `theme-changed`, and supports shaded region annotations.
- Alpine stores the theme (`$store.theme`) and the sidebar state in `localStorage`.
