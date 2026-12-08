# Alerts

Alert rules are Grafana-style threshold conditions, evaluated every minute for each site. Manage them under **Site → Alerts**.

## Anatomy of a rule

> **When** _metric_ **is** _above / below_ **threshold** **over the last** _window_

| Metric | Measured as |
| --- | --- |
| Visitors | Distinct visitors in the window |
| Pageviews | Pageviews in the window |
| JavaScript errors | Error occurrences in the window |
| Avg. response time | Mean response time of successful uptime checks (ms) |
| Failed uptime checks | Number of failed checks in the window |

Windows: 5 minutes, 15 minutes, 1 hour, 6 hours, 24 hours.

### Presets

| Preset | Rule |
| --- | --- |
| Traffic drop | Visitors below 1 over 1 hour |
| Error spike | JavaScript errors above 20 over 15 minutes |
| Slow responses | Avg. response time above 2000 ms over 15 minutes |
| Site unreachable | Failed uptime checks above 1 over 15 minutes |

A preset only fills in the form; adjust the numbers before saving. If you leave the name empty, the condition is used as the name.

## States

| State | Meaning |
| --- | --- |
| **Normal** | The condition is not met |
| **Firing** | The condition is met |
| **No data** | Nothing to measure. Only the uptime metrics can have no data (no checks in the window); traffic and error metrics count zero instead. |
| **Paused** | Rule disabled with the pause button; not evaluated |

The list shows each rule's latest value and when it was last evaluated. Firing rules sort to the top.

## Notifications

The site owner is emailed when a rule **starts firing** and again when it **resolves**. The email includes the rule name, condition and current value. There's no email for each minute it stays firing, and no email for changes between Normal and No data.

## How evaluation works

`php artisan monitor:alerts` runs every minute from the scheduler. A new rule is also evaluated immediately when you save it. Each run:

1. Measures the metric over the trailing window.
2. Compares it with the threshold.
3. Stores the state and value, and notifies only on a transition into or out of **Firing**.

Each run also writes the scheduler heartbeat that the [System page](administration.md#system-page) uses to confirm cron is working.
