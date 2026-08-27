# Deployment

How to get HostFlow onto a server and keep it healthy. Written for ordinary
shared hosting / cPanel, which is the hardest target; a VPS is strictly easier.

---

## 1. Requirements

**PHP 8.2 or newer** (tested on 8.2, 8.3 and 8.4).

Required extensions — the installer checks all of these:

| Extension | Why |
|---|---|
| `pdo_mysql` | All database access |
| `curl` | CyberPanel and gateway API calls |
| `openssl` | Credential encryption, HTTPS, SMTP TLS |
| `mbstring` | Multi-byte safe string handling |
| `json` | Configuration, payloads, logs |

Recommended:

| Extension | Effect if missing |
|---|---|
| `fileinfo` | Attachment MIME sniffing degrades (extension check still applies) |
| `zip` | Cannot accept `.zip` attachments |
| `gd` | Image handling unavailable |

**MySQL 8.0+** or **MariaDB 10.5+**, with a user holding full rights on one
database.

**Apache with `mod_rewrite`.** A tuned `.htaccess` ships with the project. On
nginx, translate it: route everything to `index.php`, and deny `/app`, `/config`,
`/database`, `/modules`, `/storage`, `/templates`, `/vendor`, `/cron` and dotfiles.

Recommended PHP settings (the bundled `.htaccess` sets the upload ones where it can):

```ini
memory_limit = 256M
max_execution_time = 120
upload_max_filesize = 8M
post_max_size = 12M
```

---

## 2. Upload

Put the repository root at your document root:

```
public_html/
├── index.php
├── .htaccess
├── app/  config/  cron/  database/  install/  modules/  public/  storage/  templates/  vendor/
```

Upload by Git (`git clone`), SFTP, or by uploading a zip and extracting in cPanel's
File Manager. Keep the directory structure exactly as it is — `.htaccess` denies
the internal directories by name.

**Subdirectory installs** (e.g. `example.com/billing/`) work: routing strips the
script directory automatically. Uncomment `RewriteBase /billing/` in `.htaccess`
if rewriting misbehaves.

`vendor/` is committed on purpose because many shared hosts have no Composer. To
manage it yourself: delete it and run `composer install --no-dev -o`.

---

## 3. Database

Create a database and user in cPanel (**MySQL Databases**) or on the CLI:

```sql
CREATE DATABASE hostflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'hostflow'@'localhost' IDENTIFIED BY 'a-long-random-password';
GRANT ALL PRIVILEGES ON hostflow.* TO 'hostflow'@'localhost';
FLUSH PRIVILEGES;
```

Note the host — usually `localhost`, but some hosts use a dedicated database
server hostname.

The installer imports the schema. To do it by hand instead:

```bash
mysql -u hostflow -p hostflow < database/schema.sql
mysql -u hostflow -p hostflow < database/seed.sql
mysql -u hostflow -p hostflow < database/email_templates.sql
```

---

## 4. Permissions

```bash
find . -type d -exec chmod 755 {} \;
find . -type f -exec chmod 644 {} \;
chmod -R 755 storage config
```

If your host runs PHP as a different user than the file owner, `775` on
`storage` and `config` may be needed. Never use `777`.

After install, tighten the config file:

```bash
chmod 640 config/config.php
```

---

## 5. Run the installer

Open `https://your-domain/install/` and complete six steps:

1. **Requirements** — everything required must pass
2. **Database** — credentials; imports schema, seed data and email templates
3. **Administrator** — your super admin account
4. **Application** — public URL (no trailing slash), site name, currency, support email
5. **Email delivery** — SMTP host, port, credentials, from address
6. **Review & install** — writes `config/config.php` with a fresh encryption key
   and cron key, creates the admin, and locks the installer

Then, immediately:

```bash
rm -rf install/
```

`storage/installed.lock` already blocks re-runs, but deleting the directory
removes the attack surface entirely.

---

## 6. Configuration file

`config/config.php` is generated and git-ignored. Review it once:

```php
'app' => [
    'url'         => 'https://billing.example.com',
    'debug'       => false,   // keep false in production
    'key'         => '...',   // base64 32 bytes
    'trust_proxy' => false,   // true ONLY behind a proxy you control
    'force_https' => true,    // emits HSTS
],
```

> **Back up `app.key` alongside your database.** It decrypts CyberPanel
> credentials, gateway secrets and the SMTP password. Lose it and those values
> must be re-entered; change it and they become unreadable.

Set `trust_proxy` to `true` only behind Cloudflare or a load balancer you control
— otherwise a client could spoof its IP and defeat rate limiting.

---

## 7. Cron

See [CRON_SETUP.md](CRON_SETUP.md). Nothing renews, suspends, provisions or emails
without it. Verify afterwards under **Admin → Cron history**.

---

## 8. SMTP

**Settings → SMTP**, then send a test from the same screen. Notes:

- Port 587 with STARTTLS is the safest default; 465 uses SSL/TLS
- Use a real mailbox on your domain, or a provider (SES, Postmark, Mailgun, Brevo)
- Set SPF, DKIM and DMARC for the sending domain, or invoices will land in spam
- Many shared hosts block outbound 25 — use 587/465 with authentication
- Mail is queued; the SMTP error for each message appears in **Admin → Mail queue**

---

## 9. Payment gateways

**Settings → Payment gateways.** For each: enable it, paste the credentials, and
copy the webhook URL shown on that page into the gateway dashboard.

| Gateway | Webhook URL | Notes |
|---|---|---|
| Razorpay | `https://your-domain/webhook/razorpay` | Subscribe to `payment.captured` and `order.paid`; the webhook secret is one you choose in the dashboard |
| PayU | `https://your-domain/webhook/payu` | Merchant key + salt; set to `live` when you go live |
| Cashfree | `https://your-domain/webhook/cashfree` | App id + secret key; a dedicated webhook secret is used if you have one |
| Manual | — | Bank transfer instructions; staff confirm funds |

Test in the gateway's sandbox first, then check **Admin → Webhook logs**: it shows
the signature result for every delivery, so a wrong secret is immediately visible.

---

## 10. CyberPanel

See [CYBERPANEL_SETUP.md](CYBERPANEL_SETUP.md): enable API access, create packages,
add the server in HostFlow, test the connection, fetch package names, and map them
onto products.

---

## 11. SSL

Serve the billing panel over HTTPS. Gateways refuse insecure callback URLs, and
sessions and credentials must not travel in the clear.

- cPanel: **SSL/TLS Status → Run AutoSSL**, or install a certificate manually
- Then set `app.url` to the `https://` URL and `force_https` to `true`
- Optionally uncomment the HTTPS redirect block in `.htaccess`

The CyberPanel API is a separate matter: its port 8090 certificate is self-signed
by default, which is why *Verify TLS certificate* is off per server unless you
install a trusted one.

---

## 12. Backups

**Admin → Backups** creates a full SQL dump in `storage/backups` (web-inaccessible)
using `mysqldump` when available and a pure-PHP dump otherwise. Download it and
store it off the server.

Back up together:

1. The database dump
2. `config/config.php` (contains `app.key`)
3. `storage/uploads/` (ticket attachments)

Restore:

```bash
mysql -u USER -p DATABASE < backup.sql
```

`cron/cleanup.php` prunes backups older than 30 days. For anything serious, also
take off-site snapshots on a schedule your host or provider supports.

---

## 13. Post-deployment checklist

- [ ] `install/` deleted
- [ ] `config/config.php` is `640` and not web-readable (`curl https://your-domain/config/config.php` → 404)
- [ ] `app.debug` is `false`
- [ ] HTTPS works and `app.url` matches it exactly
- [ ] Cron entries added and visible in **Cron history**
- [ ] SMTP test email received
- [ ] CyberPanel **Test connection** succeeds
- [ ] At least one product with a package name and a price
- [ ] A gateway enabled, webhook URL registered, sandbox payment verified
- [ ] Tax rules reviewed (or tax disabled)
- [ ] Legal pages written (**Settings → Legal pages**)
- [ ] A test order provisioned end to end, then terminated
- [ ] First backup taken and downloaded
- [ ] `app.key` stored somewhere safe

---

## 14. Upgrading

1. Take a backup (database + `config/config.php`).
2. Pull or upload the new files, keeping `config/config.php` and `storage/`.
3. Re-import `database/schema.sql` — every statement is `CREATE TABLE IF NOT
   EXISTS`, so it adds new tables without touching data. Re-import `seed.sql` and
   `email_templates.sql` too: they use `INSERT IGNORE` / `ON DUPLICATE KEY UPDATE`
   and will not overwrite settings or templates you have customised.
4. If you manage dependencies: `composer install --no-dev -o`.
5. Check **Cron history** and the dashboard for anything unhappy.

Use maintenance mode (**Settings → Maintenance**) during the change: customers see
a branded notice, staff keep working, and a bypass link is generated for you.

---

## 15. Troubleshooting

| Symptom | Likely cause |
|---|---|
| Blank page or 500 everywhere | `storage/` not writable, or bad DB credentials. Read `storage/logs/app-YYYY-MM-DD.log`. |
| Redirected to `/install/` repeatedly | `config/config.php` missing or unreadable by PHP. |
| "Dependencies are missing" | `vendor/` was not uploaded. Upload it or run `composer install`. |
| 404 on every page except the homepage | `mod_rewrite` off or `.htaccess` ignored (`AllowOverride`). |
| CSS/JS missing | The `public/` directory was not uploaded, or `app.url` is wrong. |
| Sessions drop on every request | `storage/` not writable, or `trust_proxy` wrong for your setup. |
| "Your session expired" on every form | Server clock skew, or cookies blocked because `app.url` scheme does not match reality. |
| Uploads rejected | Size caps in PHP, or the extension is not in `security.allowed_upload_ext`. |
| Emails queue but never send | Wrong SMTP settings or a blocked port — the exact error is in **Mail queue**. |

When reporting a problem, include the relevant lines from `storage/logs/`, the
matching **API log** or **Webhook log** entry, and your PHP/MySQL versions.
