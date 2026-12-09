# Configuration

All app-specific settings live in `config/analytics.php` and are read from `.env`. Standard Laravel settings (`APP_*`, `DB_*`, `MAIL_*`, `QUEUE_CONNECTION`, `CACHE_STORE`) work as usual.

## Branding

| Variable | Default | Meaning |
| --- | --- | --- |
| `APP_NAME` | `Lookvale` | Product name in the sidebar, page titles, sign-in screens and as the email sender name |
| `APP_COMPANY` | `Aloflux Ltd` | Shown as "A product of …" on the welcome page and sign-in screens |

## Traffic

| Variable | Default | Meaning |
| --- | --- | --- |
| `ANALYTICS_PAGEVIEW_DEDUPE_SECONDS` | `30` | Ignore the same IP + browser + path again within this window. `0` disables. |
| `ANALYTICS_RAW_EVENT_RETENTION_DAYS` | `0` | Delete raw pageview rows older than this many days, after they have been rolled up. `0` keeps them forever (needed for filters, goals and exports on old ranges). |
| `ANALYTICS_STRICT_ORIGIN` | `false` | Drop hits without an `Origin` header instead of trusting the payload's hostname |
| `ANALYTICS_GEOIP_DRIVER` | `http` | `http` looks up countries via geojs.io; `null` skips lookups. `CF-IPCountry` is always used when present. |
| `ANALYTICS_GEOIP_CACHE_DAYS` | `30` | How long an IP's country lookup is cached |
| `ANALYTICS_QUEUE` | `analytics` | Queue name, used only if ingest is switched back to queued jobs. It runs synchronously today. |

`session_timeout_minutes` (30) is set directly in `config/analytics.php`.

## Error tracking

| Variable | Default | Meaning |
| --- | --- | --- |
| `ANALYTICS_ERROR_RETENTION_DAYS` | `90` | Prune JS error occurrences older than this. Issues are kept. `0` keeps everything. |
| `ANALYTICS_ERRORS_PER_MINUTE` | `600` | Maximum stored occurrences per site per minute. `0` means no cap. |
| `ANALYTICS_RECORD_EXCEPTIONS` | `true` | Store this app's own exceptions for the System page |

## Page speed

| Variable | Default | Meaning |
| --- | --- | --- |
| `ANALYTICS_VITALS_RETENTION_DAYS` | `90` | Prune Web Vitals samples older than this. `0` keeps everything. |

## Uptime monitoring

| Variable | Default | Meaning |
| --- | --- | --- |
| `ANALYTICS_UPTIME_INTERVAL` | `5` | Minutes between checks of each site |
| `ANALYTICS_UPTIME_TIMEOUT` | `10` | Request timeout in seconds; the connect timeout is capped at 5 |
| `ANALYTICS_UPTIME_RETRY_DELAY_MS` | `1500` | Wait before retrying a failed check |
| `ANALYTICS_UPTIME_SLOW_MS` | `2000` | Threshold labelled "slow" on the Uptime page |
| `ANALYTICS_UPTIME_RETENTION_DAYS` | `90` | Prune individual checks older than this. Incidents are kept. |
| `ANALYTICS_UPTIME_ALLOW_PRIVATE` | `false` | Allow checks to reach private and loopback addresses. Development only; see [Uptime → Safety](uptime-monitoring.md#safety). |

## Metrics

| Variable | Default | Meaning |
| --- | --- | --- |
| `ANALYTICS_METRICS_TOKEN` | empty | Bearer token for `/metrics`. Empty disables the endpoint. |

## Mail

Downtime and alert emails use Laravel's mailer. `MAIL_MAILER=log` (the default) writes them to the log; configure SMTP or a provider for real delivery. The sender is `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME`.
