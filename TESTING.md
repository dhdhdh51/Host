# Test scenarios

Manual test plan covering the behaviour that matters. Run it against a staging
copy with a gateway in sandbox mode, and a real CyberPanel server you are happy
to create and delete test sites on.

Legend: **Expected** is what correct behaviour looks like — including the cases
where the *safe* outcome is a refusal.

---

## 1. Authentication

| # | Scenario | Expected |
|---|---|---|
| 1.1 | Register with valid details | Account created, welcome + verification email queued, redirect to sign-in |
| 1.2 | Register with an existing email | Generic "check your inbox" message; **no** hint that the address exists; no duplicate row |
| 1.3 | Register with a weak password (`password1`) | Rejected with the strength rule explained |
| 1.4 | Register with mismatched confirmation | Rejected on that field |
| 1.5 | Register with an invalid country | Rejected |
| 1.6 | Register without accepting terms (when required) | Rejected |
| 1.7 | Sign in before verifying | Redirected to the verification screen; panel locked |
| 1.8 | Click the verification link | Verified, status becomes `active`, access granted |
| 1.9 | Reuse the verification link | "Already verified" — not an error |
| 1.10 | Use an expired verification link | Refused, offer to resend |
| 1.11 | Sign in with a wrong password | Generic failure; `failed_logins` increments |
| 1.12 | Fail sign-in past the limit (default 5) | Account locked for the configured minutes; message says so |
| 1.13 | Sign in as a suspended customer | Refused with "account is not active" |
| 1.14 | Request a reset for an unknown address | Same neutral message as a known one; no email sent |
| 1.15 | Use a reset link twice | Second attempt refused |
| 1.16 | Use an expired reset link | Refused, offer a new one |
| 1.17 | Change password with the wrong current password | Refused |
| 1.18 | Change password successfully | Works; session id rotates |
| 1.19 | Sign out | Session destroyed; back button cannot reach the panel |

## 2. Catalogue, cart and pricing

| # | Scenario | Expected |
|---|---|---|
| 2.1 | Add a plan with a valid domain | In cart, price and cycle correct |
| 2.2 | Add with `http://www.Example.COM/path` | Normalised to `example.com` |
| 2.3 | Add an invalid domain (`not a domain`) | Rejected |
| 2.4 | Add a domain already hosted | Rejected with a clear reason |
| 2.5 | Add the same domain twice | Rejected the second time |
| 2.6 | **Tamper with the price** — POST a `price` field | Ignored; the stored price is charged |
| 2.7 | **Tamper with the session cart** — edit `product_id` to a pricier plan | That plan's real price is charged, not the cheap one |
| 2.8 | Change the cycle in the cart | Total re-quotes from `product_pricing` |
| 2.9 | Add a plan then hide the product in admin | Cart drops it with an explanation |
| 2.10 | Cycle disabled in admin while in cart | Rejected at checkout with a reason |
| 2.11 | Product with a setup fee | Setup fee shown separately and added |
| 2.12 | Product with `stock_limit` reached | "Out of stock" at quote time |

## 3. Coupons

| # | Scenario | Expected |
|---|---|---|
| 3.1 | Valid percentage coupon | Discount applied, total drops |
| 3.2 | Percentage coupon with a max cap | Discount capped |
| 3.3 | Fixed coupon larger than the subtotal | Discount clamped to the subtotal, never negative |
| 3.4 | Expired coupon | Rejected |
| 3.5 | Not-yet-started coupon | Rejected |
| 3.6 | Coupon at its global usage limit | Rejected |
| 3.7 | Coupon at its per-user limit | Rejected |
| 3.8 | First-order-only coupon, customer has orders | Rejected |
| 3.9 | Coupon restricted to other products | Rejected |
| 3.10 | Coupon restricted to another cycle | Rejected |
| 3.11 | Below minimum order amount | Rejected, minimum stated |
| 3.12 | Coupon deactivated after being applied | Silently dropped at checkout with a message |
| 3.13 | Brute-force codes (>20 in 15 min) | Rate limited |
| 3.14 | 100% coupon | Order total 0, no gateway, provisioned immediately |

## 4. Tax

| # | Scenario | Expected |
|---|---|---|
| 4.1 | Tax disabled | No tax on the quote or invoice |
| 4.2 | Country rule matching the customer | Applied |
| 4.3 | Country rule not matching | Not applied |
| 4.4 | State rule matching (case-insensitive) | Applied |
| 4.5 | Two rules, one compound | Second computed on the running total |
| 4.6 | Inclusive rule | Tax extracted from the price; total unchanged |
| 4.7 | Non-taxable product | No tax |
| 4.8 | Customer with no address | Falls back to `tax.default_country` |
| 4.9 | Rule deleted after invoicing | Existing invoices keep their tax |

## 5. Orders and invoicing

| # | Scenario | Expected |
|---|---|---|
| 5.1 | Place an order | Order `awaiting_payment`, services `pending`, invoice `unpaid`, confirmation email queued |
| 5.2 | Domain taken between adding and checkout | Rejected at commit; nothing written |
| 5.3 | Double-submit checkout | One order only (cart cleared) |
| 5.4 | Invoice numbering | Sequential with prefix/padding; no gaps or duplicates |
| 5.5 | Two checkouts at once | Different invoice numbers |
| 5.6 | Invoice PDF | Downloads, matches the on-screen totals |
| 5.7 | Cancel an unpaid order (admin) | Order cancelled, pending services cancelled, invoice voided |
| 5.8 | Cancel a paid order (admin) | **Refused** — refund and terminate instead |
| 5.9 | Mark an order "paid" from the status dropdown | **Refused** — payments belong on the invoice |
| 5.10 | Cancel an invoice with a payment | **Refused** — refund instead |
| 5.11 | Manual ad-hoc invoice | Created with tax from the address |

## 6. Payments

| # | Scenario | Expected |
|---|---|---|
| 6.1 | Sandbox payment through each gateway | Invoice `paid`, order `paid`→`processing`, provisioning job queued, receipt queued |
| 6.2 | Abandon the gateway page | Nothing recorded; invoice still payable |
| 6.3 | Gateway reports failure | Invoice unchanged; friendly failure message |
| 6.4 | **Forge the return URL** with fake params | Signature check fails; nothing recorded |
| 6.5 | **Replay the webhook** (same payload twice) | Second is `duplicate`; one payment row, one job, no double credit |
| 6.6 | Webhook with a wrong signature | HTTP 401, `signature_valid = 0`, not processed |
| 6.7 | Webhook for an unrelated event | Logged as ignored, HTTP 200 |
| 6.8 | Currency mismatch | Rejected and held for review; audit entry written |
| 6.9 | Underpayment | Recorded; invoice `partially_paid`; **no** provisioning |
| 6.10 | Overpayment | Recorded, flagged for review, invoice paid |
| 6.11 | Manual payment recorded by staff | Same effects as a gateway payment |
| 6.12 | Manual payment with a duplicate reference | Refused as a duplicate |
| 6.13 | Manual payment with no reference | Accepted; a unique reference is generated |
| 6.14 | Customer reports a bank transfer | Staff notified; invoice **not** marked paid |
| 6.15 | Paying an already-paid invoice | Blocked in the UI |

## 7. Refunds

| # | Scenario | Expected |
|---|---|---|
| 7.1 | Partial refund | Payment `partially_refunded`, invoice recalculated |
| 7.2 | Full refund | Payment `refunded`, invoice `refunded` |
| 7.3 | Refund more than remaining | Refused, maximum stated |
| 7.4 | Refund with service action `none` | Hosting untouched |
| 7.5 | Refund with `suspend` | Suspension queued |
| 7.6 | Refund with `terminate` | Termination queued (only because it was chosen) |
| 7.7 | API refund on an unsupported gateway | Refused with instructions to refund in the dashboard |
| 7.8 | Gateway rejects the API refund | Nothing recorded locally — no phantom refund |

## 8. CyberPanel provisioning

| # | Scenario | Expected |
|---|---|---|
| 8.1 | Test connection with good credentials | Success, version reported |
| 8.2 | Test connection with a wrong password | Clear failure mentioning API access |
| 8.3 | Test connection to an unreachable host | Timeout explained with host/port |
| 8.4 | TLS verification on with a self-signed cert | Certificate error explaining the fix |
| 8.5 | Fetch packages | Real package names listed |
| 8.6 | Provision after payment | Website created, service `active`, username stored, password encrypted, welcome email queued |
| 8.7 | Product with no package mapped | Job fails with "no CyberPanel package mapped"; payment untouched |
| 8.8 | Package name that does not exist | Job fails naming the cause |
| 8.9 | Domain already exists on the server | Job fails saying so |
| 8.10 | No active server with capacity | Job fails asking for a server |
| 8.11 | Panel down during provisioning | Job retries with backoff; customer sees "activation in progress" |
| 8.12 | Exhaust all retries | Job `failed`, service `failed`, admin email sent, **invoice still `paid`** |
| 8.13 | Retry after fixing the cause | Succeeds; no duplicate account |
| 8.14 | Run the same create job twice | Second run is a no-op ("already active") |
| 8.15 | Kill the worker mid-job | Job released after 20 minutes and retried |
| 8.16 | Suspend from admin | Site suspended on the server, email sent |
| 8.17 | Unsuspend | Site active again, email sent |
| 8.18 | Terminate with the wrong domain typed | **Refused** |
| 8.19 | Terminate correctly | Website deleted, service `terminated`, email sent |
| 8.20 | Termination fails on the panel | Falls back to suspension and says manual removal is needed |
| 8.21 | Change package | Package changed on the server and recorded |
| 8.22 | Sync a service suspended directly in CyberPanel | Local status corrected, noted in history |
| 8.23 | Reset the panel password | Rotated on the server, new value stored encrypted |
| 8.24 | Manual-setup product (auto provision off) | Service active with no panel call |
| 8.25 | SSL when DNS has not propagated | Recorded as not-yet-issued; provisioning still succeeds |

## 9. Automation

| # | Scenario | Expected |
|---|---|---|
| 9.1 | Service due in `renewal_invoice_days` | One renewal invoice, `period_start` = current due date |
| 9.2 | Run `billing.php` twice the same day | No second invoice |
| 9.3 | Reminder days reached | One reminder per stage; `reminders_sent` increments |
| 9.4 | Run reminders twice | No duplicate emails |
| 9.5 | Invoice past due | Status `overdue`, one overdue email, late fee if enabled |
| 9.6 | Overdue beyond `suspend_days` | Suspension queued once |
| 9.7 | `auto_suspend` off | Nothing suspended; run summary says so |
| 9.8 | Pay an overdue invoice | Reactivation queued automatically |
| 9.9 | Pay one of two outstanding invoices | Stays suspended; reason logged |
| 9.10 | Renewal paid | Due date advances exactly one cycle |
| 9.11 | Same renewal webhook replayed | Due date advances **once** |
| 9.12 | Monthly renewal on the 31st | Lands on the last day of a shorter month, not skipped |
| 9.13 | Overdue beyond `terminate_days`, auto-terminate off | Nothing terminated |
| 9.14 | Same, auto-terminate on | Termination queued |
| 9.15 | Auto-renew off, term ends | Service closed, no renewal invoice |
| 9.16 | Two cron runs overlapping | Second logged `skipped` |
| 9.17 | `cleanup.php` | Old logs/tokens/mail/backups pruned; audit log kept longer |
| 9.18 | Expiry notices | Sent once per service at the configured lead time |

## 10. Support

| # | Scenario | Expected |
|---|---|---|
| 10.1 | Open a ticket | Created, confirmation queued, appears for staff |
| 10.2 | Attach an allowed file | Stored outside the web root with a random name |
| 10.3 | Attach a disallowed extension (`.php`) | Rejected, reason given |
| 10.4 | Rename `shell.php` to `shell.png` | Rejected on MIME sniffing |
| 10.5 | Attach an oversized file | Rejected with the limit stated |
| 10.6 | Attach more than the allowed count | Extras skipped with a warning |
| 10.7 | Download **another customer's** attachment by id | 404 |
| 10.8 | Path traversal in a stored filename | Blocked by the realpath check |
| 10.9 | Customer replies | Status `customer_reply`, staff notified |
| 10.10 | Staff replies | Status `staff_reply`, customer emailed |
| 10.11 | Staff internal note | Visible to staff only; status unchanged; no customer email |
| 10.12 | Customer views a ticket with internal notes | Notes absent from the page source |
| 10.13 | Open >10 tickets in an hour | Rate limited |
| 10.14 | Reply to a closed ticket as a customer | Refused, told to open a new one |
| 10.15 | Auto-close after the configured days | Closed with a system message |

## 11. Authorisation

| # | Scenario | Expected |
|---|---|---|
| 11.1 | Customer opens `/admin` | Redirected to the client area |
| 11.2 | Guest opens `/client/services` | Redirected to sign-in, then returned there |
| 11.3 | Customer opens another customer's service/invoice/order/ticket by id | 404 (not 403 — no existence leak) |
| 11.4 | Support-role staff opens `/admin/settings` | Blocked with an explanation |
| 11.5 | Non-super-admin opens `/admin/staff` | Blocked |
| 11.6 | Non-super-admin posts to a payment-settings form | Blocked server-side even without the UI |
| 11.7 | Remove your own super-admin role | Refused |
| 11.8 | Deactivate your own account | Refused |
| 11.9 | Demote the last super admin | Refused |
| 11.10 | Edit the super-admin role's permissions | Refused |
| 11.11 | Revoke a permission while that staff member is signed in | Takes effect on their next request |

## 12. Security

| # | Scenario | Expected |
|---|---|---|
| 12.1 | POST any form without a CSRF token | Rejected (419), message to retry |
| 12.2 | POST with another session's token | Rejected |
| 12.3 | POST to `/webhook/razorpay` without a token | **Allowed** — signature is the auth |
| 12.4 | `<script>alert(1)</script>` in name, ticket, notes, domain | Rendered escaped everywhere |
| 12.5 | `' OR 1=1 --` in every search box | Treated as literal text; no error |
| 12.6 | `%` and `_` in a search | Treated literally, not as wildcards |
| 12.7 | Fetch `/config/config.php` | 404 |
| 12.8 | Fetch `/storage/logs/app-*.log` | 404 |
| 12.9 | Fetch `/app/Core/Database.php` | 404 |
| 12.10 | Fetch `/.git/config` | 404 |
| 12.11 | Directory listing of `/storage/uploads/` | 404 |
| 12.12 | Re-open `/install/` after installing | Refused, explains how to unlock deliberately |
| 12.13 | Read API logs for secrets | `adminPass`/tokens show as `[redacted]` |
| 12.14 | Read webhook logs for card data | Sanitised |
| 12.15 | Read the activation email for a password | Not present — only a link to reveal it |
| 12.16 | Reveal a panel password | Works, and writes an audit entry |
| 12.17 | Reveal another customer's password | 404 |
| 12.18 | Inspect `services.password` in the database | Ciphertext (`enc:v1:…`) |
| 12.19 | Inspect gateway secrets in `settings` | Ciphertext |
| 12.20 | Trigger an application error | Friendly page; no stack trace or SQL |
| 12.21 | `/cron/run` without a key | 404 |
| 12.22 | `/cron/run` with a wrong key | 404 |
| 12.23 | `/cron/run` >60 times in an hour | 429 |
| 12.24 | Check security headers | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` present; HSTS when `force_https` |
| 12.25 | Inspect the session cookie | `HttpOnly`, `SameSite=Lax`, `Secure` over HTTPS |

## 13. Maintenance, backups, reports

| # | Scenario | Expected |
|---|---|---|
| 13.1 | Enable maintenance mode as a customer | Branded 503 notice |
| 13.2 | Same, as staff | Full access |
| 13.3 | Bypass link | Grants access, remembered for the visit |
| 13.4 | Webhooks during maintenance | Still processed — payments are never lost |
| 13.5 | Create a backup | SQL file listed with size and table count |
| 13.6 | Download it | Valid dump; restores into an empty database |
| 13.7 | Backup with `mysqldump` unavailable | PHP fallback produces a valid dump |
| 13.8 | Fetch a backup by URL without signing in | 404 |
| 13.9 | Run each report | Data matches the underlying screens |
| 13.10 | Export CSV | Opens correctly in Excel (BOM + CRLF) |
| 13.11 | CSV cell starting with `=` | Prefixed with `'` — no formula injection |
| 13.12 | Inverted date range | Swapped automatically |

## 14. Responsive UI

| # | Scenario | Expected |
|---|---|---|
| 14.1 | Whole customer journey on a 360px Android browser | Fully usable: browse, order, pay, view service, open a ticket |
| 14.2 | Admin panel on mobile | Sidebar collapses to a burger; tables become stacked cards |
| 14.3 | JavaScript disabled | Every action still works — forms are real posts; only toasts, charts and modals degrade |
| 14.4 | Empty states (no products/services/invoices/tickets/logs) | Explanatory copy plus a next step, never a blank table |
| 14.5 | Print an invoice | Clean layout, no navigation |

---

## Automated smoke test

For a fast regression check, script the money path and assert the invariants:

1. Load `schema.sql` + `seed.sql` into a scratch database
2. Create an admin, a customer, a product with pricing
3. `OrderService::place()` → assert order, services, invoice and totals
4. `PaymentService::recordPayment()` → assert invoice `paid` and one queued job
5. **Call `recordPayment()` again with the same transaction id** → assert
   `duplicate`, still one payment row and one job
6. Run `cron/billing.php` twice → assert exactly one renewal invoice
7. Render key routes through `Kernel` → assert HTTP 200 and no missing template

Steps 5 and 6 are the two that protect real money; keep them in any CI you add.
