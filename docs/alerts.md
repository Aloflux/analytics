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

The site owner and the site's [editors](team-access.md) are emailed when a rule **starts firing** and again when it **resolves**. The email includes the rule name, condition and current value. There's no email for each minute it stays firing, and no email for changes between Normal and No data.

## Notification channels

Besides email, a site can post to up to 10 channels, set up under **Alerts → Notification channels**:

| Type | URL |
| --- | --- |
| Slack | An incoming webhook, `https://hooks.slack.com/…` |
| Discord | A channel webhook, `https://discord.com/api/webhooks/…` |
| Webhook | Any `https` URL; receives signed JSON |

Each channel picks which events it receives:

| Event | When |
| --- | --- |
| `alert.firing` / `alert.resolved` | An alert rule starts firing / resolves |
| `uptime.down` / `uptime.up` | The uptime monitor opens / closes an incident (sent even if downtime emails are off) |
| `issue.new` | The first occurrence of a new error issue |
| `issue.regressed` | A resolved issue happens again |

**Test** sends a sample message straight away. The result of the last delivery (delivered, or the error) is shown on each channel. Failed deliveries aren't retried. Webhook URLs are stored encrypted, and the server refuses to post to private or reserved addresses, the same rule as [uptime checks](uptime-monitoring.md#safety). Deliveries triggered by tracked pages (new issues) happen after the response is sent, so a slow endpoint never slows the tracker.

### Webhook payload

```json
{
  "event": "issue.new",
  "site": { "id": 3, "name": "Shop", "domain": "shop.example.com" },
  "title": "New issue: TypeError",
  "text": "Cannot read properties of undefined (reading 'id')",
  "url": "https://your-analytics-host/sites/3/errors/41",
  "fields": { "Site": "shop.example.com", "Page": "/checkout", "Release": "1.4.2" },
  "data": { "issue_id": 41, "type": "TypeError", "message": "…", "release": "1.4.2" },
  "sent_at": "2026-12-09T10:15:00+00:00"
}
```

Headers: `X-Webhook-Event`, `X-Webhook-Timestamp` and `X-Webhook-Signature: sha256=<hex>`, where the signature is the HMAC-SHA256 of `timestamp + "." + body` with the channel's signing secret. The secret is shown once, right after the channel is added. To verify in PHP:

```php
$expected = 'sha256='.hash_hmac('sha256', $request->header('X-Webhook-Timestamp').'.'.$request->getContent(), $secret);
abort_unless(hash_equals($expected, $request->header('X-Webhook-Signature')), 401);
```

## How evaluation works

`php artisan monitor:alerts` runs every minute from the scheduler. A new rule is also evaluated immediately when you save it. Each run:

1. Measures the metric over the trailing window.
2. Compares it with the threshold.
3. Stores the state and value, and notifies only on a transition into or out of **Firing**.

Each run also writes the scheduler heartbeat that the [System page](administration.md#system-page) uses to confirm cron is working.
