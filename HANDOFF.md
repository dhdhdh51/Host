# HANDOFF — prompt for the next AI session

Copy everything below the line into a fresh session. It is written as an
instruction prompt, not as documentation. Delete this file once the remaining
work is done.

---

## Your task

Continue **HostFlow**, a production-ready CyberPanel hosting billing & automation
platform, in `dhdhdh51/Host` (working copy `/projects/sandbox/Host`, branch
**`feat/cyberpanel-billing-platform`**, already pushed).

The specification is the PDF at the repo root:
`CyberPanel Hosting Billing & Automation Platform.pdf` (61 sections). Extract it
with:

```bash
pip3 install pypdf -q
cd /projects/sandbox && python3 -c "
from pypdf import PdfReader
r = PdfReader('Host/CyberPanel Hosting Billing & Automation Platform.pdf')
open('_pdf.txt','w').write('\n'.join(p.extract_text() or '' for p in r.pages))"
```

**The platform is functionally complete and verified.** Do not restart or
rewrite. Read the code, then do the remaining items below.

## Verified state

`php -l` is clean on all 222 PHP files. A 62-assertion end-to-end smoke test
passes against MariaDB 10.11, covering: schema load, server-side pricing with
tax, price-tampering resistance, order placement, duplicate-domain refusal,
payment recording, **replayed-webhook deduplication**, currency-mismatch refusal,
underpayment not provisioning, **idempotent renewal invoicing across repeated
cron runs**, credential encryption at rest, the audit trail, and rendering of
every public route.

Run it (single shell invocation — only `/projects` persists between calls, so it
installs and starts MariaDB itself):

```bash
cd /projects/sandbox && sh _dev_test.sh
```

Helpers live outside the repo: `_dev_test.sh` (install + start DB + run test),
`_smoke.php` (the test), `_dev_db.sh` (DB for ad-hoc commands, socket in
`$HF_SOCK`, db `hostflow`, user `hostflow`/`hostflowpw`, port 13306). Do not
commit them.

## What exists

* **`app/Core/`** — Kernel, Router, Request, Response, Controller, Database (PDO,
  nested transactions), Auth + RBAC, Session (secure cookies, fingerprint,
  rotation), Csrf, Encryption (AES-256-GCM), Validator, Logger (redacting),
  Paginator, RateLimiter, View, exceptions.
* **`app/Middleware/`** — auth, guest, customer, admin, superadmin,
  `permission:<name>`, csrf, maintenance.
* **`database/`** — `schema.sql` (44 tables), `seed.sql` (4 roles, 27 permissions,
  114 settings, 4 departments), `email_templates.sql` (18 templates).
* **`install/`** — 6-step web installer, writes `config/config.php` +
  `storage/installed.lock`.
* **16 repositories, 22 services** — pricing, cart, coupons, tax, orders,
  invoices, invoice PDF (FPDF), payments, checkout, provisioning, service
  management, billing automation, tickets, mail (PHPMailer + queue),
  notifications, reports (+CSV), backups, settings, audit, cron runner.
* **`modules/cyberpanel/`** — client + endpoint map, verified against upstream
  CyberPanel source; admin-overridable via the `cyberpanel.endpoints` setting.
* **`modules/payments/`** — PayU, Razorpay, Cashfree, Manual; signature schemes
  verified against official docs.
* **`modules/domain/`** — registrar interface + honest manual registrar.
* **`cron/`** — 7 workers + shared bootstrap, DB-locked, logged, idempotent.
* **Controllers** — 4 public, 4 auth, 10 client, 19 admin, 2 webhook.
* **87 templates**, all referenced views present (verified). Original CSS design
  system + dependency-free JS (canvas charts, toasts, modals, credential reveal).
* **Docs** — `README.md`, `DEPLOYMENT.md`, `CYBERPANEL_SETUP.md`,
  `CRON_SETUP.md`, `TESTING.md` (14 sections, ~200 scenarios).

## Hard rules — keep following them

1. PHP 8.2+, MySQL 8, PDO prepared statements. No framework, no Node, no build
   step. Must run on shared hosting.
2. **Never trust the frontend.** Prices/tax/discounts are recomputed in
   `PricingService`. The cart session holds only ids, cycles and domains.
3. **Never trust a payment redirect.** Only a verified signature or a
   server-to-server query records a payment.
4. **Idempotency in the database:** unique keys on
   `payments(gateway, transaction_id)`, `provisioning_jobs.idempotency_key`,
   `payment_transactions.idempotency_key`.
5. **Failed provisioning never fails the payment** (spec §49).
6. Provisioning is queued, never inline.
7. No invented CyberPanel endpoints — verify against real source/docs.
8. Secrets encrypted at rest; never logged, never rendered into a form, never
   emailed. Logs go through `Logger::redact()`.
9. Escape output with `e()`. CSRF everywhere except `/webhook/*`.
10. No fake UI — every button hits a real action.

## Remaining work

1. **Manual QA against a real CyberPanel server.** The provisioning path is
   unit-verified but has never talked to a live panel from this codebase. Follow
   `CYBERPANEL_SETUP.md` §8 and `TESTING.md` §8: add a server, test the
   connection, fetch packages, order a test plan, record a manual payment, run
   the provisioning worker, then exercise suspend → unsuspend → terminate.
   Expect to adjust `modules/cyberpanel/Endpoints.php` success keys if your
   CyberPanel build differs — that is what the setting override is for.

2. **Gateway sandbox QA.** `TESTING.md` §6. Especially: replay a webhook and
   confirm the second delivery logs as `duplicate` with no second payment row.

3. **Optional features not built** (all deliberate, none blocking):
   * disk/bandwidth usage on the service page (CyberPanel `getUsageData`)
   * a real registrar API module (interface and manual driver already exist)
   * customer-facing database/email management per service
   * two-factor authentication for staff

4. **If you add a payment gateway or control panel:** implement
   `GatewayInterface` / `ControlPanelInterface` and register it in
   `GatewayManager` / `PanelFactory`. Do not touch the billing core.

## Conventions

* Repositories own SQL; services own business rules; controllers own HTTP;
  templates only display. Never put SQL in a controller or template.
* Lists paginate server-side via `BaseRepository::paginateQuery()` +
  `templates/partials/pagination.php`.
* Financial writes go inside `Database::transaction()`.
* `AuditLogger::log()` for staff actions, `::system()` for automation,
  `::service()` for per-service events.
* Tables use `class="data stack"` with `data-label` attributes so they collapse
  to cards under 820px.
* Admin templates receive exactly what their controller passes — read the
  controller first.
* Comments explain *why*. No emoji in code or UI copy.

## Before you finish

```bash
cd /projects/sandbox/Host
for f in $(find app modules templates cron install -name '*.php') routes.php index.php bootstrap.php; do
  php -l "$f" | grep -v 'No syntax errors'
done
composer dump-autoload -o
cd /projects/sandbox && sh _dev_test.sh   # must stay 0 failed
```

Commit to `feat/cyberpanel-billing-platform` and push. Check for an existing PR:

```bash
gh api "repos/dhdhdh51/Host/pulls?state=all&per_page=10"
```

If it is merged or closed, branch again and open a new PR with
`gh api repos/dhdhdh51/Host/pulls -f title=... -f body=... -f head=... -f base=main`
(`gh pr create` fails in this environment).
