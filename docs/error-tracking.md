# Error tracking

The tracking snippet doubles as a lightweight, Sentry-style error tracker for the sites you monitor. There is nothing extra to install.

## What is captured

| Source | Captured automatically |
| --- | --- |
| Uncaught exceptions (`window.onerror`) | Yes, with type, message, file, line, column and stack trace |
| Unhandled promise rejections | Yes. Non-`Error` reasons are reported as `UnhandledRejection` |
| Errors you catch yourself | Call `analytics.captureError(err)` |
| Server errors (HTTP 5xx) | Yes. A `fetch` or XHR call to the site (or its subdomains) that gets a 5xx is reported as `HttpError`, e.g. `POST /api/orders/:id returned HTTP 500`, even when your code handles the response. So is a page that itself loaded with a 5xx, provided the error page includes the snippet. Numeric and ID-like path segments become `:id` so one broken endpoint is one issue. 4xx responses only appear as breadcrumbs. Opt out with `data-http-errors="false"`. |

```js
try {
  await checkout()
} catch (err) {
  analytics.captureError(err)   // recorded as "Captured" rather than "Uncaught"
  showToast('Something went wrong')
}
```

To keep the volume sensible, the snippet sends at most **10 distinct errors per page load** and never sends the same error twice in one page load. To turn reporting off on a page, use `data-errors="false"`. To turn it off for a whole site, use **Settings → Monitoring → Error tracking**.

> Errors thrown by scripts on another domain (CDNs, third-party widgets) arrive as `Script error.` with no details. Browsers hide them unless the script is loaded with `crossorigin="anonymous"` and served with CORS headers.

## Server errors

The browser only ever sees “HTTP 500”: the real exception happens on the site's server. To see it (exception class, message, file, line, stack trace, request and environment), have the site's backend send its exceptions to `POST /api/collect/server-error` with the site's `domain`. Nothing needs to be set up in the dashboard: like the tracking snippet, a report is filed under the site that tracks that domain (and parent sites that roll up its subdomains).

For Laravel, **Settings → Server errors** has a copy-paste `bootstrap/app.php` snippet that hooks into `$exceptions->report()`. Laravel keeps logging as usual, and 404s and validation errors aren't sent because Laravel doesn't report them.

**Optional key.** Because reports are matched by domain, anyone could send fake ones for it, as with the tracking snippet. To prevent that, press **Require a key** in the same section. From then on, only reports with `Authorization: Bearer <key>` are accepted for the site. The key is stored encrypted and can be rotated, or removed to go back to domain matching.

| Field | Required | Notes |
| --- | --- | --- |
| `domain` | yes, unless `url` is on the site or a key is sent | The site's domain |
| `type` | no (default `Exception`) | Exception class. Grouped with `message` and `file` |
| `message` | no | Numbers, ids and quoted values are ignored when grouping |
| `file`, `line` | no | Shown as `file:line` on the issue |
| `stack` | no | Up to 16,000 characters are kept |
| `url`, `method` | no | Only the path is stored; the query string is dropped |
| `ip`, `user_agent` | no | The visitor's. Used to count affected users (daily salted hash) and the browser |
| `release`, `environment` | no | |

The response is `202` with the issue id, `404` when no site accepts keyless reports for the domain, `401` for an unknown key, or `204` when error tracking is off for the site. Reports are limited to 600 a minute per domain (or key) and IP, and they count towards the site's error limit. Server issues carry a **Server** badge, show **Endpoints** and **Environments** instead of browsers, and trigger the same `issue.new` / `issue.regressed` channel messages.

## Issues (grouping)

Occurrences are grouped into **issues** by fingerprint: error type, plus the message with numbers, hex ids, UUIDs and quoted strings normalised, plus the script URL without its query string. So these all land in one issue:

```
TypeError: Cannot read properties of undefined (reading 'id') at item 42   /app.js?v=1
TypeError: Cannot read properties of undefined (reading 'id') at item 43   /app.js?v=2
```

## The Errors page

**Site → Errors** shows, for the selected period:

| Metric | Meaning |
| --- | --- |
| Errors | Total occurrences |
| Issues | Distinct issues that occurred |
| Affected visitors | Distinct (daily) visitor hashes that hit an error |
| Crash-free sessions | Share of sessions with no error |

Below that are an errors-per-day chart, **Release health** (when the snippet sets `data-release`), and the issue list, with tabs for **Unresolved / Resolved / Ignored / All**. Issues first seen within 24 hours carry a **New** badge, and issues that came back after being resolved in the last 7 days carry a **Regressed** badge.

Opening an issue shows:

- Its occurrence chart, first and last seen, and all-time count
- The stack trace from the most recent occurrence, plus the page, browser, OS, device and release it happened on
- First seen in / latest in / regressed in release
- **Breadcrumbs** from the most recent occurrence ([below](#breadcrumbs))
- Breakdowns by release, page, browser and operating system
- The 20 most recent occurrences, each marked uncaught or captured

## Breadcrumbs

The snippet keeps the last 30 things that happened on the page in memory and sends them with each error. Nothing is sent on its own.

| Kind | Recorded |
| --- | --- |
| `navigation` | Page load and client-side route changes (`/cart → /checkout`) |
| `click` | The clicked element: tag, id or first two classes, and the label of buttons and links (`button#pay "Pay now"`). Never what was typed into a field |
| `fetch` / `xhr` | Method, URL **without its query string**, status and duration. The snippet's own requests are left out |
| `console` | `console.error` and `console.warn` messages |
| `error` | Earlier errors on the page, and the error itself as the last item |

The issue page shows them as a timeline, timed relative to the error. The server drops unknown kinds, strips query strings again and caps each message at 300 characters.

## Releases

Add `data-release="1.4.2"` (or a commit SHA) to the script tag. Then:

- each issue records the release it was **first seen in**, the **latest** release it happened in, and the release it **regressed in** if it came back after being resolved,
- **Release health** on the Errors page lists the latest 8 releases in the period with sessions, crash-free sessions, errors and new issues. Click one to filter the Errors page to that release.

## Resolving and ignoring

| Action | Effect |
| --- | --- |
| **Resolve** | Moves the issue to Resolved. If the error happens again it **reopens automatically** (a regression). |
| **Ignore** | Hides the issue from the default view. New occurrences are still counted but don't reopen it. |
| **Reopen** | Back to Unresolved. |

## Limits and retention

- `ANALYTICS_ERRORS_PER_MINUTE` (default 600) caps stored occurrences per site per minute, so one broken deploy can't flood the database.
- Occurrences older than `ANALYTICS_ERROR_RETENTION_DAYS` (default 90) are pruned nightly. Issues and their all-time counts are kept.
- Errors use the same anonymous daily visitor hash as pageviews. No IP addresses or user identifiers are stored.

Want an email when errors spike? Add an [alert rule](alerts.md) on **JavaScript errors**. To hear about every new or regressed issue, add a [notification channel](alerts.md#notification-channels).
