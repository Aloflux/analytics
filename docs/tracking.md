# Tracking

Everything on a tracked site goes through one file, `public/tracker.js`, served by this app.

```html
<script defer src="https://your-analytics-host/tracker.js" data-site="example.com"></script>
```

Paste it right before `</body>`. The snippet with your host already filled in is on every site's dashboard under **Tracking snippet**.

| Attribute | Default | Meaning |
| --- | --- | --- |
| `data-site` | the page's hostname | The site's domain as registered here |
| `data-errors` | `true` | Set to `"false"` to turn off [error tracking](error-tracking.md) on that page |
| `data-vitals` | `true` | Set to `"false"` to turn off [page speed](web-vitals.md) measurement on that page |
| `data-release` | none | Your app's version or commit SHA, e.g. `"1.4.2"` (max 64 characters). See [Releases](#releases) |

## What it records

- **Pageviews**: pathname, external referrer host and `utm_source` / `utm_medium` / `utm_campaign`, sent to `POST /api/collect`.
- **Time on page**: sent with `sendBeacon` to `POST /api/collect/duration` when the tab is hidden, the page unloads or the route changes.
- **Single-page apps**: `history.pushState`, `replaceState` and `popstate` count as new pageviews, so React, Vue, Livewire and similar routers work without extra code.
- **Custom events**: see below.
- **JavaScript errors** with breadcrumbs: see [Error tracking](error-tracking.md).
- **Page speed** (Core Web Vitals): see [Page speed](web-vitals.md).

The script uses no cookies and no `localStorage`, and does no fingerprinting. It locates its own `<script>` tag even when `document.currentScript` is unavailable, and derives the API host from its own `src`, so the same file works locally and in production.

## Releases

Set `data-release` to the version of the site that's running. Fill it in from your build or deploy (a version number, or the git commit SHA) so it changes with every release:

```html
<script defer src="https://your-analytics-host/tracker.js" data-site="example.com" data-release="1.4.2"></script>
```

The release is stored on pageviews, errors and page speed samples. That gives you, per release:

- which release an issue was **first seen in**, and which release it **regressed in** after being resolved,
- **crash-free sessions**, error counts and new issues (Errors page → Release health),
- p75 LCP, INP and CLS (Page speed page → Releases).

## Custom events

```js
analytics.track('Signup', { plan: 'pro', seats: 3 })
```

Or with no JavaScript, on any clickable element:

```html
<button data-analytics-event="Signup" data-analytics-prop-plan="pro">Start trial</button>
```

- Names are up to 120 characters.
- Up to 10 properties per event. Values are flattened to strings (up to 255 characters), and nested objects are dropped.
- Calls made before the script loads can be queued with a stub:

  ```js
  window.analytics = window.analytics || { q: [], track: function () { this.q.push(arguments) } }
  ```

Custom events appear on the dashboard under **Custom events** once any exist.

## Goals

Goals turn events or pages into conversions. Add them under **Site → Settings → Goals**:

| Type | Match | Example |
| --- | --- | --- |
| Event | Exact event name | `Signup` |
| Pageview | A path; `*` matches any run of characters | `/thank-you`, `/docs/*` |

The dashboard's **Goals** card shows converted visitors and the conversion rate (converted visitors ÷ all visitors in the same period and filters).

## Subdomains

Each site has a **Subdomain traffic** setting:

| Mode | Behaviour |
| --- | --- |
| Don't include subdomains | Only the exact domain counts. |
| All subdomains | Visits to any `*.example.com` also count here. |
| Only selected subdomains | Only the subdomains you list (for example `blog, shop`) count here. |

A subdomain can also be its own site. It always keeps its own dashboard; opting in on the parent adds its visits to the parent as well. With subdomains included, the dashboard gains a **Subdomains** breakdown and filter.

## Which site a hit belongs to

Hits are attributed using the browser-set `Origin` header, which page scripts cannot change, so copying your snippet onto another domain does not inject traffic into your site. Requests without an `Origin` header (server-side scripts, curl) fall back to the payload, unless `ANALYTICS_STRICT_ORIGIN=true`, in which case they are dropped.

The ingestion endpoints are public by necessity and are rate limited to 300 requests per minute per IP, and 60 per minute per IP and user agent.

## Privacy model

| Stored | Not stored |
| --- | --- |
| Daily-rotating hash of salt + IP | The raw IP address |
| Pathname, external referrer host, UTM tags | The full referrer URL |
| Device type, browser, OS, country code | Any visitor identity across days |
| Error message, stack trace, page | Names, emails or user ids of visitors |

The salt changes at midnight, so the same person gets a new hash each day and days cannot be joined. Session and "seen today" state live in the cache with a short TTL. Bots are dropped using `CrawlerDetect`, and repeat refreshes of the same page within 30 seconds are ignored.
