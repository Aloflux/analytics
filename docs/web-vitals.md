# Page speed (Web Vitals)

The tracking snippet measures how fast each page loads and responds in your visitors' real browsers. There's nothing extra to install. Results are on **Site → Page speed**.

## What is measured

| Metric | Measures | Good | Poor |
| --- | --- | --- | --- |
| **LCP** (Largest Contentful Paint) | How long until the main content is visible | ≤ 2.5 s | > 4 s |
| **INP** (Interaction to Next Paint) | How quickly the page responds to clicks, taps and keys | ≤ 200 ms | > 500 ms |
| **CLS** (Cumulative Layout Shift) | How much the layout jumps while loading | ≤ 0.1 | > 0.25 |
| FCP (First Contentful Paint) | How long until anything appears | ≤ 1.8 s | > 3 s |
| TTFB (Time to First Byte) | How long the server takes to start responding | ≤ 800 ms | > 1.8 s |

LCP, INP and CLS are Google's Core Web Vitals, and the thresholds are Google's. FCP and TTFB help explain a slow LCP.

Every figure on the page is the **75th percentile (p75)**: 75% of page loads were this fast or faster. That's how Google judges a page.

## How it works

- The snippet uses the browser's `PerformanceObserver` API and sends one beacon to `POST /api/collect/vitals` when the visitor hides or leaves the page.
- Only the page as first loaded is measured. In single-page apps, client-side route changes aren't measured separately.
- Chrome and Edge report all five metrics. Safari and Firefox report fewer (for example no INP or CLS in some versions), so sample counts differ between metrics.
- Each row stores the page, metric, value, rating, device type and release. Nothing that identifies the visitor is kept.
- Turn it off on a page with `data-vitals="false"` on the script tag.

## The Page speed page

- One card per Core Web Vital with its p75, rating, and the share of good / needs-improvement / poor page loads. Click a card to chart that metric.
- A per-day p75 chart for the selected metric.
- The busiest pages with p75 LCP, INP and CLS. Click a page to filter to it.
- Releases (when the snippet sets [`data-release`](tracking.md#releases)), to compare page speed before and after a deploy.
- A device switch: all, desktop, mobile or tablet.

The site dashboard shows a **Page speed** card with p75 LCP for the selected period.

## Retention

Samples older than `ANALYTICS_VITALS_RETENTION_DAYS` (default 90) are pruned nightly. `0` keeps them forever.
