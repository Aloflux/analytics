# Administration

## Super admins

A super admin manages **user accounts and the data they own**. It is not a way into other people's sites: site dashboards, errors, uptime, alerts and settings stay private to each site's owner, and a super admin gets the same `403` as anyone else there.

A super admin can:

- manage every account on **Admin → Users** ([below](#user-management))
- open the **System** page ([below](#system-page))
- use their own sites like any other user

The account menu shows a **Super admin** badge.

### `php artisan create:super-admin`

```bash
php artisan create:super-admin
```

Prompts for:

1. **Email**. If an account with this email exists, you're asked to promote it.
2. **Name** and **password** (new accounts only). The password must be at least 8 characters.

New super admin accounts are created with the email already verified. Non-interactive use, for scripts and deploys:

```bash
php artisan create:super-admin --name="Ada Lovelace" --email=ada@example.com --password='a-long-passphrase'
php artisan create:super-admin --email=existing@example.com --no-interaction   # promote an existing user
php artisan create:super-admin --email=ada@example.com --revoke                # remove super admin rights
```

The `is_super_admin` flag can only be set from the console. It is not mass-assignable, so the profile form or a crafted request cannot grant it.

## User management

**Admin → Users** (`/admin/users`) lists every account with its status, number of sites, last sign-in and join date. Filter by **Active**, **Suspended**, **Unverified** or **Super admins**, and search by name or email.

### Creating a user

**New user** asks for a name and email. The account gets a random password and the person is emailed a link to set their own, so the admin never sees or sends a password. Tick **Mark email as verified** to skip the verification email.

### A user's page

| Section | What it does |
| --- | --- |
| Header actions | **Send password reset** emails a reset link. **Export data** downloads a JSON file with the account, its sites' settings, goals, alert rules and daily totals. Raw pageview rows are not included; the owner can export them from each site's Export page. |
| Sites and data | Each site with the pageviews, JavaScript errors and uptime checks stored for it, and its last pageview. **Clear data** deletes everything collected for the site (traffic, custom events, errors, uptime history) and keeps the site, its snippet, goals and alert rules. **Delete site** removes the site and all its data. There is no link into the dashboard. |
| Account details | Edit name and email, and mark the email verified or unverified. |
| Access | **Suspend** (with an optional reason, shown only to admins) or **Reactivate**. |
| Delete account | Deletes the account, all its sites and all their data. You must type the account's email to confirm. |
| Admin activity | The audit trail for this account (see below). |

### Suspension

A suspended user:

- cannot sign in (the login form says the account is suspended)
- is signed out of any open session on their next request
- keeps their data, and their sites keep collecting traffic, errors and uptime checks

Reactivating restores access immediately.

### Protected accounts

You cannot suspend or delete **your own account** or **another super admin** from the web UI. To remove a super admin, revoke the flag from the console first (`php artisan create:super-admin --email=… --revoke`). Promoting someone to super admin is also console-only.

### Audit trail

Every admin action (create, update, suspend, reactivate, password reset, export, clear site data, delete site, delete account) is written to `admin_activities` with the admin, the time and the IP address. The entry keeps the account's email as text, so it still reads correctly after the account is deleted.

## System page

`/system` is visible to super admins only.

| Section | Contents |
| --- | --- |
| Status badge | All systems normal / Needs attention / Degraded, from the checks below |
| Totals | Users, sites, sites currently down, pageviews today, distinct exceptions seen in 24 hours |
| Health checks | See below |
| All sites, last 24 hours | Hourly pageviews against JavaScript errors across every site |
| Application exceptions | This app's own server errors (see below) |
| All sites | Every site with its owner (links to the owner's user page), uptime state, today's pageviews and open issues. Sites are listed for an overview only; their dashboards are not linked. |

### Health checks

| Check | OK when | Warns / fails when |
| --- | --- | --- |
| Database | `select 1` answers | Slower than 250 ms / unreachable |
| Cache | Write + read round-trip works | Read fails / store errors |
| Scheduler | Heartbeat from `monitor:alerts` within 3 minutes | Never ran (no cron) / stale |
| Queue | Database queue has no job older than 15 minutes (`sync` is always OK) | Old jobs waiting |
| Failed jobs | None in the last 24 hours | Any recent failures |
| Disk | Under 85 % used | ≥ 85 % warns, ≥ 95 % fails |

### Application exceptions

Every exception Laravel *reports* (the same ones that reach the log; 404s, validation errors and auth redirects are not reported) is also stored in `system_exceptions`, grouped by class, file and line. Each group keeps:

- occurrence count, first and last seen
- the latest message and full stack trace
- the last request (method + URL, or the console command) and the signed-in user, if any

**Resolve** an exception once it's fixed. It reopens automatically if it happens again. **Clear resolved** deletes resolved entries. Recording never interferes with normal error handling. If the database itself is down, the exception is still logged as usual. Turn recording off with `ANALYTICS_RECORD_EXCEPTIONS=false`.

## Prometheus `/metrics` and Grafana

For a full Grafana setup, expose metrics in Prometheus text format:

```dotenv
ANALYTICS_METRICS_TOKEN=a-long-random-string
```

```bash
curl -H "Authorization: Bearer a-long-random-string" https://your-analytics-host/metrics
```

Without a token configured, the endpoint returns `404`. With a wrong or missing token, it returns `401`. It is limited to 60 requests per minute.

| Metric | Labels | Meaning |
| --- | --- | --- |
| `analytics_site_up` | `site` | 1 if the last uptime check passed, 0 if it failed |
| `analytics_site_response_ms` | `site` | Average successful response time over the last hour |
| `analytics_pageviews_today` | `site` | Pageviews since midnight (server time) |
| `analytics_visitors_today` | `site` | Unique visitors since midnight |
| `analytics_js_errors_today` | `site` | JavaScript errors since midnight |
| `analytics_alerts_firing` | `site` | Alert rules currently firing |
| `analytics_system_exceptions_unresolved` | none | Distinct unresolved application exceptions |
| `analytics_failed_jobs` | none | Rows in `failed_jobs` |

Example Prometheus scrape job:

```yaml
scrape_configs:
  - job_name: analytics
    scheme: https
    metrics_path: /metrics
    authorization:
      type: Bearer
      credentials: a-long-random-string
    static_configs:
      - targets: ['your-analytics-host']
```

Then in Grafana, add Prometheus as a data source and chart, for example, `analytics_site_up == 0` (sites down) or `analytics_site_response_ms`.
