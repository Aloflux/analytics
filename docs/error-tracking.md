# Error tracking

The tracking snippet doubles as a lightweight, Sentry-style error tracker for the sites you monitor. There is nothing extra to install.

## What is captured

| Source | Captured automatically |
| --- | --- |
| Uncaught exceptions (`window.onerror`) | Yes, with type, message, file, line, column and stack trace |
| Unhandled promise rejections | Yes. Non-`Error` reasons are reported as `UnhandledRejection` |
| Errors you catch yourself | Call `analytics.captureError(err)` |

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
