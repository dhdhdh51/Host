# HostFlow

A hosting billing and automation platform for providers running **CyberPanel**.
Customers order a plan, pay online, and their hosting account is created
automatically — no manual step, no WHMCS licence.

Built as plain **PHP 8.2 + MySQL 8** with an MVC-inspired structure. No
framework, no Node, no build step: upload it to ordinary shared hosting and run
the installer.

---

## Contents

- [What it does](#what-it-does)
- [Screens](#screens)
- [Technology](#technology)
- [Installation](#installation)
- [Configuration](#configuration)
- [Cron jobs](#cron-jobs)
- [CyberPanel integration](#cyberpanel-integration)
- [Payment gateways](#payment-gateways)
- [Email](#email)
- [Security](#security)
- [Project structure](#project-structure)
- [Troubleshooting](#troubleshooting)
- [Licence](#licence)

---

## What it does

**For customers**

- Register, verify their email, and manage their own profile and password
- Browse plans, add to cart, apply a coupon, see tax before paying
- Pay with Razorpay, PayU, Cashfree or a bank transfer
- Get hosting provisioned automatically once the payment is verified
- See service details, nameservers, and reveal their control panel password on demand
- Download PDF invoices, pay renewals, toggle auto-renewal, request cancellation
- Open support tickets with attachments and get in-dashboard notifications

**For the provider**

- Dashboard with revenue, orders, services, tickets, queue health and cron health
- Products mapped to CyberPanel packages with per-cycle pricing
- Multiple CyberPanel servers with capacity limits and automatic server selection
- A provisioning queue with retries, backoff and manual retry
- Invoices, payments, refunds, coupons and tax rules
- Automatic renewal invoicing, reminders, overdue flags, suspension and termination
- Tickets, email templates, reports with CSV export, audit/API/webhook/cron logs
- Database backups, maintenance mode, staff accounts with per-permission roles

### Design decisions worth knowing

| Decision | Why |
|---|---|
| Prices are never read from the request | `PricingService` re-quotes everything server-side, so a tampered form or session cannot change what is charged. |
| Payments are only recorded from a verified source | A signed webhook or a server-to-server status query. A browser landing on a "success" URL proves nothing. |
| Provisioning is queued, never inline | Checkout stays fast when CyberPanel is slow, and a panel outage becomes a retry instead of a failed payment. |
| A failed setup never fails the payment | The payment stays `paid`, the service goes to `failed`, the job retries, staff are emailed, and the customer is told activation is in progress. |
| Idempotency is enforced in the database | Unique keys on `payments(gateway, transaction_id)`, `provisioning_jobs.idempotency_key` and `payment_transactions.idempotency_key` mean a replayed webhook cannot double-charge or create a second hosting account. |
| Credentials are encrypted at rest | CyberPanel passwords/tokens, gateway secrets and the SMTP password use AES-256-GCM with a key kept outside the database. |
| Passwords are never emailed | The client area reveals the initial control panel password on request, and the disclosure is written to the audit log. |

---

## Screens

| Area | Routes |
|---|---|
| Public site | `/`, `/hosting`, `/hosting/{slug}`, `/features`, `/contact`, `/terms`, `/privacy`, `/refund-policy` |
| Cart & checkout | `/cart`, `/checkout` |
| Customer panel | `/client`, `/client/services`, `/client/invoices`, `/client/orders`, `/client/domains`, `/client/tickets`, `/client/profile` |
| Admin panel | `/admin` plus customers, products, servers, orders, invoices, payments, services, provisioning, coupons, taxes, domains, tickets, emails, reports, logs, settings, staff, backups |
| Machine endpoints | `POST /webhook/{gateway}`, `GET /cron/run` |

---

## Technology

- PHP 8.2+ (tested on 8.2–8.4), MySQL 8 or MariaDB 10.5+
- PDO with prepared statements only
- PHPMailer for SMTP, FPDF for invoice PDFs (both vendored)
- Original CSS design system and dependency-free JavaScript (canvas charts, no chart library)
- Apache with `mod_rewrite` (a bundled `.htaccess` handles routing and hardening)

Deliberately **not** used: Laravel, Node.js, React, Vue, Next.js, or any build step.

---

## Installation

1. **Upload** the project so that the repository root is your document root
   (or a subdirectory — routing handles both).

2. **Create a MySQL database** and a user with full rights on it.

3. **Permissions** — make these writable by the web server:

   ```
   chmod -R 755 storage config
   ```

4. **Open `/install/`** in a browser and follow six steps: requirements check →
   database (imports the schema) → super administrator → application URL and
   currency → SMTP → finish.

5. **Delete the `install/` directory.** The installer also writes
   `storage/installed.lock` to block re-runs, but removing it is better.

6. **Add the cron jobs** shown on the final installer screen (see
   [CRON_SETUP.md](CRON_SETUP.md)).

7. **Sign in at `/login`** and configure, in this order: a CyberPanel server →
   a product mapped to a package → a payment gateway → tax rules if you charge tax.

`vendor/` is committed because many shared hosts have no Composer. To manage
dependencies yourself, delete it and run `composer install --no-dev -o`.

---

## Configuration

`config/config.php` is written by the installer and is git-ignored. It holds only
bootstrap values — everything else is editable in the admin panel.

```php
return [
    'app' => [
        'url'         => 'https://billing.example.com', // no trailing slash
        'debug'       => false,
        'key'         => '...',   // base64 32 bytes - protects stored secrets
        'trust_proxy' => false,   // true only behind a proxy you control
        'force_https' => true,
    ],
    'db'      => ['host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => '', 'pass' => '', 'charset' => 'utf8mb4'],
    'session' => ['name' => 'hostflow_session', 'lifetime' => 7200],
    'cron'    => ['http_key' => '...'], // empty disables the HTTP cron trigger
];
```

> **Back up `app.key` with your database.** Change it and every stored CyberPanel
> password, gateway secret and SMTP password becomes unreadable.

See `config/config.example.php` for the annotated version.

Runtime settings live in **Admin → Settings**, grouped as: general, branding,
billing, tax, automation, provisioning, CyberPanel, payment gateways, SMTP,
email, security, support, notifications, maintenance and legal pages. Secrets are
shown masked; submitting the mask leaves the stored value untouched.

---

## Cron jobs

Automation does not work without cron. Full details in
[CRON_SETUP.md](CRON_SETUP.md); the short version:

```cron
*/5 * * * *  php /path/to/cron/provisioning.php  >/dev/null 2>&1
*/5 * * * *  php /path/to/cron/email_queue.php   >/dev/null 2>&1
15 2 * * *   php /path/to/cron/billing.php       >/dev/null 2>&1
30 2 * * *   php /path/to/cron/suspension.php    >/dev/null 2>&1
45 2 * * *   php /path/to/cron/termination.php   >/dev/null 2>&1
0  3 * * *   php /path/to/cron/notifications.php >/dev/null 2>&1
30 3 * * *   php /path/to/cron/cleanup.php       >/dev/null 2>&1
```

Every run is recorded under **Admin → Cron history**, and the dashboard warns
when a job has not run recently. Runs are guarded by a database lock, so an
overlapping tick is skipped rather than duplicating work.

---

## CyberPanel integration

Set up steps are in [CYBERPANEL_SETUP.md](CYBERPANEL_SETUP.md). In brief:

1. In CyberPanel, enable API access for the admin user (**Users → API Access**).
2. Create the hosting packages you intend to sell.
3. In HostFlow, add the server under **Admin → Servers** with its hostname, port
   (8090 by default), admin username, admin password and — recommended — the API
   token. Use **Test connection**, then **Fetch packages** to see the exact
   package names.
4. Put a package name on each product. Nothing is hardcoded.

All panel code is isolated in `modules/cyberpanel/`. The endpoint map in
`Endpoints.php` mirrors CyberPanel's own routes and can be overridden per
installation from **Settings → CyberPanel** (`cyberpanel.endpoints`, JSON), for
builds that renamed an action. Adding another control panel means implementing
`ControlPanelInterface` and registering it in `PanelFactory` — the billing core is
untouched.

---

## Payment gateways

| Gateway | Flow | Verification |
|---|---|---|
| **Razorpay** | Orders API + Checkout | Checkout signature, then a server-side payment fetch. Webhook: `X-Razorpay-Signature` (HMAC-SHA256 over the raw body). |
| **PayU** | Hosted checkout (signed form POST) | Reverse hash on return, then the `verify_payment` server-to-server command — the only thing trusted. |
| **Cashfree** | Orders API + JS checkout | Server-side order/payments query. Webhook: `x-webhook-signature` = base64 HMAC-SHA256 of `timestamp + rawBody`. |
| **Manual / bank transfer** | Instructions shown to the customer | None — staff confirm the funds and record the payment. Cannot self-activate hosting. |

Enable and configure each under **Settings → Payment gateways**, then paste the
webhook URL shown there (`/webhook/razorpay`, `/webhook/payu`,
`/webhook/cashfree`) into the gateway dashboard. Adding a gateway means
implementing `GatewayInterface` and registering it in `GatewayManager`.

Every attempt is logged in **Admin → Webhook logs** with the signature result, so
a misconfigured secret is obvious.

---

## Email

Configure SMTP under **Settings → SMTP** and send a test from the same screen.
Messages are queued and delivered by `cron/email_queue.php`, so a slow mail
server never delays checkout or a webhook.

18 templates ship pre-written (welcome, verification, password reset, order,
payment, invoice, reminder, overdue, service activated/suspended/reactivated/
terminated/expiring, ticket created/reply, plus admin alerts). Edit them under
**Admin → Email templates**; branding lives once in
`templates/emails/layout.php`.

---

## Security

- PDO prepared statements everywhere; no string-built SQL
- CSRF tokens on every state-changing request (webhooks authenticate by signature)
- Output escaped with `e()` in templates
- `password_hash()` for passwords; strength rules on every entry point
- Session: secure/HttpOnly/SameSite cookies, periodic ID rotation, fingerprint binding, regeneration on privilege change
- Rate limiting on login, registration, password reset, coupons, tickets, contact form and webhooks; per-account lockout
- Role-based permissions checked by middleware *and* re-checked in controllers
- Uploads: extension allow-list, MIME sniffing, size cap, random names outside the web root, ownership check on download
- Audit log for every staff action; API and webhook logs with secrets stripped
- Financial writes inside database transactions
- Friendly error pages; SQL errors, stack traces, paths and credentials never reach the browser

Test scenarios are listed in [TESTING.md](TESTING.md).

---

## Project structure

```
app/
  Core/          framework: kernel, router, database, auth, session, csrf, validator...
  Controllers/   PublicSite, Auth, Client, Admin, Webhook
  Middleware/    auth, guest, customer, admin, superadmin, permission, csrf, maintenance
  Repositories/  all SQL lives here
  Services/      business rules: pricing, orders, invoices, payments, provisioning, billing...
  Helpers/       global functions
config/          config.php (generated, git-ignored) + config.example.php
cron/            7 workers + shared bootstrap
database/        schema.sql, seed.sql, email_templates.sql
install/         web installer
modules/
  cyberpanel/    control panel driver + endpoint map
  payments/      payu, razorpay, cashfree, manual
  domain/        registrar interface + manual registrar
public/assets/   css, js
storage/         logs, cache, uploads, backups (deny-listed from the web)
templates/       layouts, partials, public, auth, client, admin, emails, errors
index.php        front controller
routes.php       route table
```

Layering rule: **repositories own SQL, services own business rules, controllers
own HTTP, templates only display.**

---

## Troubleshooting

**Everything 500s after install** — check `storage/logs/`. Usually
`storage/` is not writable, or `config/config.php` has the wrong credentials.

**Provisioning never happens** — is `cron/provisioning.php` running (Admin → Cron
history)? Is provisioning enabled in Settings? Does the product have a package
name? Open the job under Admin → Provisioning to see the exact CyberPanel error.

**"Could not authorize access to API"** — API access is not enabled for that
CyberPanel user, or the password is wrong. Re-test under Admin → Servers.

**TLS errors talking to CyberPanel** — port 8090 uses a self-signed certificate
by default; leave *Verify TLS certificate* off, or install a trusted certificate.

**Payments not marked paid** — check Admin → Webhook logs. `Signature rejected`
means the webhook secret does not match the gateway dashboard.

**Emails not arriving** — Admin → Mail queue shows the SMTP error per message.
Send a test from Settings → SMTP.

**Customer says hosting is late** — the customer view intentionally says
"activation in progress" while the queue retries. Admin → Provisioning has the
real error.

---

## Licence

MIT. CyberPanel, Razorpay, PayU and Cashfree are trademarks of their respective
owners; this project is not affiliated with or endorsed by any of them, and
contains no WHMCS code or assets.
