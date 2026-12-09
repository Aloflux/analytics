# Dashboard & export

## Sites

**All sites** lists every site you own or that's been [shared with you](team-access.md) with today's pageviews and a coloured initial. Your own sites show their timezone; shared ones show your role. A red dot next to a site means its last uptime check failed.

The **site switcher** at the top of the sidebar shows the selected site. Click it to pick another one: the list is searchable once you have more than five sites (type to filter, arrow keys to move, Enter to open the first match), shows your role on shared sites and a red dot on sites that are down. Switching keeps you in the same section, so going from Errors on one site lands on Errors for the next. The last site you opened stays selected on pages like All sites and Profile.

Below the switcher are the selected site's sections: **Dashboard**, **Errors**, **Page speed**, **Uptime**, **Alerts**, **Export**, **Team** and **Settings** (Settings only for the owner and editors).

## Site dashboard

| Section | Contents |
| --- | --- |
| Header | Site name, live visitor count (last 5 minutes), domain, Export and Settings buttons |
| Tracking snippet | Copy-to-clipboard snippet; expanded automatically until the first pageview arrives |
| Overview | Visitors, pageviews, bounce rate (single-page sessions), average time on page |
| Visitors chart | Daily unique visitors for the selected period |
| Health | Uptime status with 30-day availability and average response time; JS errors in the period and unresolved issues |
| Breakdowns | Goals, custom events, top pages, referrers, countries (with flags), devices, browsers, subdomains |

### Periods

The period menu offers Today, Yesterday, Last 7 / 14 / 30 / 90 days, This month, Last month, Last 12 months, All time and Custom (a date-range form). The resolved date span is shown next to the menu.

### Traffic filters

Click a row in any breakdown (a page, referrer, country…) to filter the whole report by it, or open **Filter** to choose from dropdowns for page, source, device, country, browser, UTM source and subdomain. Active filters show as chips. Remove one with its ×, or use **Clear traffic filters**. Filters and period live in the URL, so a filtered view can be bookmarked.

### Auto-refresh

The **Auto-refresh** button, in the style of Grafana's refresh picker, reloads the page every 30 s, 1 m, 5 m or 15 m. It is available on the dashboard, Errors, Uptime, Alerts and System pages. The choice is remembered per browser. Refreshing pauses while the tab is hidden or while you are typing in a field.

## Export

**Export** (also in the sidebar) uses the same period and filters as the dashboard and offers:

- The same four headline numbers.
- **CSV downloads**: pageviews (every hit), daily totals, pages, referrers, countries, devices, browsers, operating systems and UTM sources. File names include the domain and dates.
- A paginated **pageview table**, newest first, with time, page, source, country, device, browser and duration.

## Interface

- **Theme**: system, light or dark. Switch it from the sidebar footer or the account menu. The choice is stored in the browser and applied before the first paint, so there's no flash. Charts recolour instantly.
- **Sidebar**: collapses to an icon rail on desktop (with tooltips) and becomes a drawer on mobile.
- **Breadcrumbs**: `Sites / Site / Page` in the top bar.
- Every page is responsive down to phone width.
