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

Below that are an errors-per-day chart and the issue list, with tabs for **Unresolved / Resolved / Ignored / All**. Issues first seen within 24 hours carry a **New** badge.

Opening an issue shows:

- Its occurrence chart, first and last seen, and all-time count
- The stack trace from the most recent occurrence, plus the page, browser, OS and device it happened on
- Breakdowns by page, browser and operating system
- The 20 most recent occurrences, each marked uncaught or captured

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

Want an email when errors spike? Add an [alert rule](alerts.md) on **JavaScript errors**.
