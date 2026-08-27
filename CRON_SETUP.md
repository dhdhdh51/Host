# Cron setup

Automation is what makes this a billing platform rather than an order form.
Without cron there are no renewal invoices, no reminders, no suspensions, no
provisioning and no outbound email.

---

## The jobs

| Script | Suggested schedule | What it does |
|---|---|---|
| `cron/provisioning.php` | every 5 minutes | Drains the provisioning queue: create, suspend, unsuspend, terminate, change package, issue SSL, sync |
| `cron/email_queue.php` | every 5 minutes | Delivers queued email with bounded retries |
| `cron/billing.php` | daily, 02:15 | Renewal invoices, payment reminders, overdue flags, late fees |
| `cron/suspension.php` | daily, 02:30 | Queues suspension for overdue services |
| `cron/termination.php` | daily, 02:45 | Queues termination for long-overdue services (**off by default**) |
| `cron/notifications.php` | daily, 03:00 | Expiry notices, domain expiry, auto-closing answered tickets |
| `cron/cleanup.php` | daily, 03:30 | Log retention, expired tokens, delivered mail, old backups |

Order matters only in that `billing.php` should run before `suspension.php`, and
`suspension.php` before `termination.php`.

---

## Standard crontab

Replace `/home/USER/billing` with your real path and `php` with the CLI binary
your host provides (on cPanel this is often `/usr/local/bin/php`; check with
`which php`).

```cron
*/5 * * * *  php /home/USER/billing/cron/provisioning.php  >/dev/null 2>&1
*/5 * * * *  php /home/USER/billing/cron/email_queue.php   >/dev/null 2>&1
15 2 * * *   php /home/USER/billing/cron/billing.php       >/dev/null 2>&1
30 2 * * *   php /home/USER/billing/cron/suspension.php    >/dev/null 2>&1
45 2 * * *   php /home/USER/billing/cron/termination.php   >/dev/null 2>&1
0  3 * * *   php /home/USER/billing/cron/notifications.php >/dev/null 2>&1
30 3 * * *   php /home/USER/billing/cron/cleanup.php       >/dev/null 2>&1
```

All schedules are in the server's timezone; HostFlow stores and reports
everything in UTC.

### cPanel

**Cron Jobs → Add New Cron Job.** Use *Twice per hour* / *Once per day* presets or
paste the timings above. Leave the email field blank unless you want output —
every run is already recorded in the database.

### If your host allows only one cron entry

Chain them:

```cron
*/5 * * * * cd /home/USER/billing && php cron/provisioning.php >/dev/null 2>&1; php cron/email_queue.php >/dev/null 2>&1
```

…and run the daily jobs from a second entry, or use the HTTP trigger below.

---

## HTTP trigger (no shell cron)

If your host offers no shell cron, use an external scheduler (cron-job.org,
UptimeRobot, GitHub Actions, another server) to call:

```
https://your-domain/cron/run?job=billing&key=YOUR_CRON_HTTP_KEY
```

Valid `job` values: `provisioning`, `email_queue`, `billing`, `suspension`,
`termination`, `notifications`, `cleanup`.

The key is `cron.http_key` in `config/config.php` (generated at install). The
endpoint:

- returns **404** when no key is configured, so it is disabled by default
- returns **404** on a wrong key, so it is not advertised
- compares the key in constant time
- is rate limited to 60 calls per hour per IP
- returns JSON with the job output

Keep the key secret — it can trigger billing.

---

## Verifying it works

1. Run one by hand and read the output:

   ```bash
   php /home/USER/billing/cron/billing.php
   ```

   You should see a start line, any per-record notes, and a summary with
   `status`, `processed` and `failed`.

2. Check **Admin → Cron history**. Every run stores its status, counters,
   duration and a summary of what it did.

3. The admin dashboard shows an *Automation health* panel and warns when a job
   has not run in over two days.

---

## Safety properties

- **No overlap.** Each job takes a lock row in `cron_locks`. A second run while
  the first is still going is skipped and logged as `skipped`, not queued up.
- **Stale locks self-heal.** Locks expire (15–45 minutes depending on the job), so
  a killed process cannot block billing forever.
- **Idempotent.** Renewal invoicing keys on the service's current due date, so
  running `billing.php` twice in a day cannot invoice twice. Reminders count in
  `invoices.reminders_sent`. Provisioning jobs are claimed with a conditional
  update, so two workers never process the same job.
- **Isolated failures.** One bad record is logged and the loop continues; the
  summary reports the failure count.
- **Bounded work.** Batch sizes are configurable in **Settings → Automation**
  (`automation.provisioning_batch_size`, `automation.email_batch_size`), so a
  backlog is drained steadily rather than exhausting memory.

---

## Tuning

**Settings → Automation** controls the whole timeline — nothing is hardcoded:

| Setting | Default | Meaning |
|---|---|---|
| `automation.renewal_invoice_days` | 10 | Raise the renewal invoice this many days before the due date |
| `automation.reminder_days` | `7,3,1` | Reminder schedule, days before due |
| `automation.overdue_days` | 1 | Flag overdue this many days after due |
| `automation.grace_period_days` | 0 | Extra grace before suspension counting |
| `automation.suspend_days` | 5 | Suspend this many days past due |
| `automation.terminate_days` | 15 | Terminate this many days past due |
| `automation.auto_suspend` | on | Master switch for suspension |
| `automation.auto_terminate` | **off** | Master switch for termination — it deletes data, so enable deliberately |
| `automation.expiry_notice_days` | 7 | Send an expiry notice this many days ahead |
| `automation.log_retention_days` | 120 | API/webhook/cron log retention (audit logs are kept 3× longer) |

---

## Troubleshooting

**Nothing runs.** Use the absolute path to the PHP CLI binary. `php-cgi` will not
work. Test by hand first.

**"HostFlow is not configured yet."** The job cannot find `config/config.php` —
you are running it from the wrong directory or path.

**Every run says `skipped`.** A stale lock. It clears itself at expiry, or:
`DELETE FROM cron_locks WHERE name = 'billing';`

**Jobs run but nothing happens.** Check the relevant master switch in Settings,
and read the run summary in Cron history — it says exactly what it looked at.

**Provisioning queue only grows.** `cron/provisioning.php` is not running, or
every job is failing. Open a job under Admin → Provisioning for the real error.
