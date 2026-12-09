# Administration

## Roles

There are two kinds of account, and they don't overlap.

| | Regular user | Super admin |
| --- | --- | --- |
| **Job** | Runs their own sites | Runs the platform: accounts and system health |
| **Lands on** | All sites | Admin → Overview |
| **Sidebar** | Site switcher, then the selected site's Dashboard, Errors, Page speed, Uptime, Alerts, Export, Team, Settings; All sites, Add site | Overview, Users, Activity log, System |
| **Sites** | Add, edit and delete their own; share them as viewer or editor ([Team access](team-access.md)); dashboards, filters, goals, events, export | None. Can't own, open, create or change any site, or be added to one |
| **Monitoring** | Error tracking, uptime, alert rules and emails for their sites | Platform health and this app's own exceptions |
| **Accounts** | Their own profile, password and account deletion | Every account: create, edit, suspend, export, delete data, delete ([below](#user-management)) |
| **Can see** | Their own sites and sites shared with them | Account details and, per user, each site's domain and data totals (read-only). Never site dashboards or analytics |
| **Created by** | Signing up, or a super admin's invite | The console only (`create:super-admin`) |

The account menu shows a **Super admin** badge. If you need to track your own sites as well, use a separate regular account.

## Super admins

A super admin is kept out of the site area entirely. Opening any `/sites/…` page redirects to Admin → Overview, and any site action (create, update, delete, goals, alerts, …) is refused with `403`. `SitePolicy` refuses super admins too, so the rule holds wherever sites are authorized.

If an existing user who owns sites is promoted, those sites stay in the database and keep collecting data. They are hidden from the account while it is an admin and come back if admin rights are revoked. `create:super-admin` warns about this when promoting.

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

## Admin overview

`/admin` is the super admin's home page. Everything on it is aggregated; no individual site is shown.

| Section | Contents |
| --- | --- |
| Accounts | Users, new in the last 7 and 30 days, active (signed in) in the last 30 days, suspended, unverified. Suspended and unverified link to the filtered user list. |
| Sign-ups | New accounts per day over the last 30 days |
| Newest accounts | The five most recent sign-ups |
| Platform | Sites tracked, sites down now, pageviews and JavaScript errors received today, database size, and the health checks with an overall status |
| App exceptions | The latest unresolved server exceptions |
| Recent admin activity | The latest entries from the activity log |

## User management

**Admin → Users** (`/admin/users`) lists every account with its status, number of sites, last sign-in and join date. Filter by **Active**, **Suspended**, **Unverified** or **Super admins**, and search by name or email.

### Creating a user

**New user** asks for a name and email. The account gets a random password and the person is emailed a link to set their own, so the admin never sees or sends a password. Tick **Mark email as verified** to skip the verification email.

### A user's page

| Section | What it does |
| --- | --- |
| Header actions | **Send password reset** emails a reset link. **Export data** downloads a JSON file with the account, its sites' settings, goals, alert rules and daily totals. Raw pageview rows are not included; the owner can export them from each site's Export page. |
| Sites and data | Read-only. Each site's domain with the pageviews, JavaScript errors and uptime checks stored for it, and its last pageview. No per-site actions and no link into the dashboard. |
| Account details | Edit name and email, and mark the email verified or unverified. |
| Access | **Suspend** (with an optional reason, shown only to admins) or **Reactivate**. |
| Delete collected data | Deletes everything tracked for all the account's sites (traffic, custom events, JavaScript errors, uptime history) and keeps the account and its site settings, so tracking continues from zero. For a reset the user asked for. You must type the account's email to confirm. |
| Delete account | Deletes the account, all its sites and all their data. You must type the account's email to confirm. |
| Admin activity | The audit trail for this account (see below). |

### View as

**View as** on a user's page shows the app exactly as that person sees it: their sites, shared sites, dashboards, errors and settings pages. Use it to answer "why can't I see X?" without asking for screenshots.

- **Read-only.** Saving, deleting, adding people and CSV downloads are refused with a message. The only actions that work are **Back to admin** and signing out (which signs you out completely).
- **Clearly marked.** A banner across the top names the account you're viewing. Admin pages are closed until you go back.
- **Time-limited.** It ends on its own after 60 minutes.
- **Audited.** Starting it adds a "Viewed as" entry to the [activity log](#activity-log).
- Not available for your own account, other super admins or suspended accounts.

Your own sign-in never changes, so the person you're viewing isn't signed out and doesn't see anything.

### Suspension

A suspended user:

- cannot sign in (the login form says the account is suspended)
- is signed out of any open session on their next request
- keeps their data, and their sites keep collecting traffic, errors and uptime checks

Reactivating restores access immediately.

### Protected accounts

You cannot suspend or delete **your own account** or **another super admin** from the web UI. To remove a super admin, revoke the flag from the console first (`php artisan create:super-admin --email=… --revoke`). Promoting someone to super admin is also console-only.

## Activity log

Every admin action (create, update, suspend, reactivate, password reset, export, delete collected data, delete account) is written to `admin_activities` with the admin, the time and the IP address. The entry keeps the account's email as text, so it still reads correctly after the account is deleted.

**Admin → Activity log** (`/admin/activity`) lists every entry, newest first, filterable by account email, action and admin. Each user's page also shows the entries for that account.

## System page

`/admin/system` covers the platform itself. It doesn't list individual sites.

| Section | Contents |
| --- | --- |
| Status badge | All systems normal / Needs attention / Degraded, from the checks below |
| Health checks | See below |
| Ingestion, last 24 hours | Pageviews and JavaScript errors received per hour, all sites combined |
| Application exceptions | This app's own server errors (see below) |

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
