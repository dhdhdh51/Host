<?php
/**
 * Installer UI. Rendered by install/index.php, which supplies:
 *   $step, $steps, $errors, $notice, $state, $token, $alreadyInstalled, $done, $result
 *
 * @var int                   $step
 * @var array<int,string>     $steps
 * @var list<string>          $errors
 * @var string|null           $notice
 * @var array<string,mixed>   $state
 * @var string                $token
 * @var bool                  $alreadyInstalled
 * @var bool                  $done
 * @var array<string,mixed>   $result
 */
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Install HostFlow</title>
<style>
    :root {
        --bg: #0b1120; --panel: #ffffff; --ink: #0f172a; --muted: #64748b;
        --line: #e2e8f0; --brand: #4f46e5; --brand-dark: #4338ca;
        --ok: #059669; --bad: #dc2626; --warn: #d97706;
    }
    * { box-sizing: border-box; }
    body {
        margin: 0; font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
        background: linear-gradient(160deg, #0b1120 0%, #1e1b4b 55%, #312e81 100%);
        color: var(--ink); min-height: 100vh; padding: 32px 16px;
    }
    .shell { max-width: 880px; margin: 0 auto; }
    .brand { display: flex; align-items: center; gap: 12px; color: #e2e8f0; margin-bottom: 24px; }
    .brand .mark {
        width: 38px; height: 38px; border-radius: 10px; background: #6366f1; color: #fff;
        display: grid; place-items: center; font-weight: 700; font-size: 18px;
    }
    .brand h1 { font-size: 19px; margin: 0; font-weight: 650; letter-spacing: -0.01em; }
    .brand p { margin: 2px 0 0; font-size: 13px; color: #a5b4fc; }
    .card { background: var(--panel); border-radius: 16px; box-shadow: 0 24px 60px rgba(2,6,23,.35); overflow: hidden; }
    .steps { display: flex; flex-wrap: wrap; gap: 4px; padding: 16px 20px; border-bottom: 1px solid var(--line); background: #f8fafc; }
    .steps li { list-style: none; font-size: 12.5px; color: var(--muted); display: flex; align-items: center; gap: 6px; padding: 4px 8px; border-radius: 999px; }
    .steps li .n { width: 20px; height: 20px; border-radius: 999px; background: #e2e8f0; color: #475569; display: grid; place-items: center; font-size: 11px; font-weight: 600; }
    .steps li.active { background: #eef2ff; color: var(--brand-dark); font-weight: 600; }
    .steps li.active .n { background: var(--brand); color: #fff; }
    .steps li.done .n { background: var(--ok); color: #fff; }
    .body { padding: 28px 28px 32px; }
    h2 { margin: 0 0 6px; font-size: 21px; letter-spacing: -0.01em; }
    .lede { margin: 0 0 22px; color: var(--muted); font-size: 14px; line-height: 1.55; }
    .alert { border-radius: 10px; padding: 12px 14px; font-size: 13.5px; margin-bottom: 18px; line-height: 1.5; }
    .alert.bad { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
    .alert.ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
    .alert.info { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; }
    .alert ul { margin: 6px 0 0; padding-left: 18px; }
    table.checks { width: 100%; border-collapse: collapse; font-size: 13.5px; }
    table.checks td { padding: 9px 6px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
    table.checks td.state { width: 90px; font-weight: 600; }
    .pill { font-size: 11.5px; padding: 2px 9px; border-radius: 999px; display: inline-block; }
    .pill.ok { background: #ecfdf5; color: #065f46; }
    .pill.bad { background: #fef2f2; color: #991b1b; }
    .pill.warn { background: #fffbeb; color: #92400e; }
    .detail { color: var(--muted); font-size: 12.5px; }
    .grid { display: grid; gap: 16px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .grid .full { grid-column: 1 / -1; }
    label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
    input[type=text], input[type=email], input[type=password], input[type=number], select, textarea {
        width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 9px; font-size: 14px;
        font-family: inherit; background: #fff; color: var(--ink);
    }
    input:focus, select:focus, textarea:focus { outline: 2px solid #c7d2fe; border-color: var(--brand); }
    .hint { font-size: 12px; color: var(--muted); margin-top: 5px; line-height: 1.45; }
    .check { display: flex; gap: 9px; align-items: flex-start; font-size: 13.5px; }
    .check input { margin-top: 3px; }
    .actions { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-top: 26px; }
    .btn {
        display: inline-block; background: var(--brand); color: #fff; border: 0; border-radius: 9px;
        padding: 11px 20px; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none;
    }
    .btn:hover { background: var(--brand-dark); }
    .btn.ghost { background: #f1f5f9; color: #334155; }
    .kv { width: 100%; border-collapse: collapse; font-size: 13.5px; margin: 6px 0 18px; }
    .kv td { padding: 8px 10px; border: 1px solid var(--line); }
    .kv td:first-child { background: #f8fafc; width: 190px; font-weight: 600; }
    code { background: #f1f5f9; padding: 2px 6px; border-radius: 5px; font-size: 12.5px; word-break: break-all; }
    pre { background: #0f172a; color: #e2e8f0; padding: 14px; border-radius: 10px; font-size: 12.5px; overflow-x: auto; }
    @media (max-width: 640px) { .grid { grid-template-columns: 1fr; } .body { padding: 22px 18px 26px; } }
</style>
</head>
<body>
<div class="shell">
    <div class="brand">
        <div class="mark">H</div>
        <div>
            <h1>HostFlow Installer</h1>
            <p>Hosting billing &amp; CyberPanel automation platform</p>
        </div>
    </div>

    <div class="card">
        <?php if (!$alreadyInstalled): ?>
            <ul class="steps">
                <?php foreach ($steps as $number => $label): ?>
                    <li class="<?= $number === $step ? 'active' : ($number < $step ? 'done' : '') ?>">
                        <span class="n"><?= $number < $step ? '&#10003;' : $number ?></span>
                        <span><?= h($label) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <div class="body">
            <?php if ($errors !== []): ?>
                <div class="alert bad">
                    <strong>We could not continue:</strong>
                    <ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul>
                </div>
            <?php endif; ?>
            <?php if ($notice !== null): ?>
                <div class="alert info"><?= h($notice) ?></div>
            <?php endif; ?>

            <?php if ($alreadyInstalled): ?>
                <h2>HostFlow is already installed</h2>
                <p class="lede">
                    The installer is locked because <code>storage/installed.lock</code> exists. This prevents anyone from
                    re-running setup against your live database.
                </p>
                <div class="alert info">
                    To reinstall deliberately, delete <code>storage/installed.lock</code> and
                    <code>config/config.php</code> from the server, then reload this page.
                    <strong>For security, delete the <code>install/</code> directory now that setup is complete.</strong>
                </div>
                <p><a class="btn" href="../">Go to the application</a></p>

            <?php elseif ($step === 1): ?>
                <h2>System requirements</h2>
                <p class="lede">
                    HostFlow runs on ordinary PHP shared hosting. Everything marked required must pass before setup continues.
                </p>
                <table class="checks">
                    <?php foreach (requirementChecks() as $check): ?>
                        <tr>
                            <td class="state">
                                <?php if ($check['ok']): ?>
                                    <span class="pill ok">Pass</span>
                                <?php elseif ($check['required']): ?>
                                    <span class="pill bad">Fail</span>
                                <?php else: ?>
                                    <span class="pill warn">Optional</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= h($check['label']) ?></div>
                                <div class="detail"><?= h($check['detail']) ?></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                <form method="post" class="actions">
                    <input type="hidden" name="_token" value="<?= h($token) ?>">
                    <input type="hidden" name="step" value="1">
                    <span class="detail">Storage directories are created automatically when permissions allow it.</span>
                    <button class="btn" type="submit">Continue</button>
                </form>

            <?php elseif ($step === 2): ?>
                <h2>Database connection</h2>
                <p class="lede">
                    Enter the MySQL 8 (or MariaDB 10.5+) credentials created in your hosting control panel.
                    The schema, baseline settings and email templates are imported here.
                </p>
                <form method="post">
                    <input type="hidden" name="_token" value="<?= h($token) ?>">
                    <input type="hidden" name="step" value="2">
                    <div class="grid">
                        <div>
                            <label for="db_host">Database host</label>
                            <input id="db_host" name="db_host" type="text" value="<?= h($state['db_host'] ?? ($_POST['db_host'] ?? 'localhost')) ?>" required>
                            <div class="hint">Usually <code>localhost</code> on cPanel.</div>
                        </div>
                        <div>
                            <label for="db_port">Port</label>
                            <input id="db_port" name="db_port" type="number" value="<?= h($state['db_port'] ?? ($_POST['db_port'] ?? 3306)) ?>">
                        </div>
                        <div>
                            <label for="db_name">Database name</label>
                            <input id="db_name" name="db_name" type="text" value="<?= h($state['db_name'] ?? ($_POST['db_name'] ?? '')) ?>" required>
                        </div>
                        <div>
                            <label for="db_user">Database user</label>
                            <input id="db_user" name="db_user" type="text" value="<?= h($state['db_user'] ?? ($_POST['db_user'] ?? '')) ?>" required>
                        </div>
                        <div class="full">
                            <label for="db_pass">Database password</label>
                            <input id="db_pass" name="db_pass" type="password" autocomplete="new-password" value="<?= h($_POST['db_pass'] ?? '') ?>">
                        </div>
                        <div class="full check">
                            <input id="create_database" name="create_database" type="checkbox" <?= isset($_POST['create_database']) ? 'checked' : '' ?>>
                            <label for="create_database" style="font-weight:500">
                                Create the database if it does not exist (needs CREATE privileges - most shared hosts do not allow this).
                            </label>
                        </div>
                        <div class="full check">
                            <input id="confirm_existing" name="confirm_existing" type="checkbox" <?= isset($_POST['confirm_existing']) ? 'checked' : '' ?>>
                            <label for="confirm_existing" style="font-weight:500">
                                This database already has HostFlow data and I want to reuse it (nothing is deleted).
                            </label>
                        </div>
                    </div>
                    <div class="actions">
                        <a class="btn ghost" href="?step=1">Back</a>
                        <button class="btn" type="submit">Test connection &amp; import schema</button>
                    </div>
                </form>

            <?php elseif ($step === 3): ?>
                <h2>Super administrator</h2>
                <p class="lede">
                    This account gets unrestricted access: staff, servers, gateway credentials and settings.
                    Passwords are stored with <code>password_hash()</code> - never in plain text.
                </p>
                <form method="post">
                    <input type="hidden" name="_token" value="<?= h($token) ?>">
                    <input type="hidden" name="step" value="3">
                    <div class="grid">
                        <div>
                            <label for="first_name">First name</label>
                            <input id="first_name" name="first_name" type="text" value="<?= h($state['first_name'] ?? ($_POST['first_name'] ?? '')) ?>" required>
                        </div>
                        <div>
                            <label for="last_name">Last name</label>
                            <input id="last_name" name="last_name" type="text" value="<?= h($state['last_name'] ?? ($_POST['last_name'] ?? '')) ?>" required>
                        </div>
                        <div class="full">
                            <label for="email">Email address</label>
                            <input id="email" name="email" type="email" value="<?= h($state['email'] ?? ($_POST['email'] ?? '')) ?>" required>
                            <div class="hint">Used to sign in and to receive provisioning failure alerts.</div>
                        </div>
                        <div>
                            <label for="password">Password</label>
                            <input id="password" name="password" type="password" autocomplete="new-password" required>
                            <div class="hint">Minimum 10 characters with upper case, lower case, a number and a symbol.</div>
                        </div>
                        <div>
                            <label for="password_confirmation">Confirm password</label>
                            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                        </div>
                    </div>
                    <div class="actions">
                        <a class="btn ghost" href="?step=2">Back</a>
                        <button class="btn" type="submit">Continue</button>
                    </div>
                </form>

            <?php elseif ($step === 4): ?>
                <h2>Application</h2>
                <p class="lede">
                    The application URL is used in emails, invoices and payment gateway callbacks, so it must match
                    exactly how customers reach the site.
                </p>
                <form method="post">
                    <input type="hidden" name="_token" value="<?= h($token) ?>">
                    <input type="hidden" name="step" value="4">
                    <div class="grid">
                        <div class="full">
                            <label for="app_url">Application URL</label>
                            <input id="app_url" name="app_url" type="text" value="<?= h($state['app_url'] ?? ($_POST['app_url'] ?? guessAppUrl())) ?>" required>
                            <div class="hint">No trailing slash. Use HTTPS in production - gateways reject insecure callback URLs.</div>
                        </div>
                        <div>
                            <label for="site_name">Site name</label>
                            <input id="site_name" name="site_name" type="text" value="<?= h($state['site_name'] ?? ($_POST['site_name'] ?? 'HostFlow')) ?>" required>
                        </div>
                        <div>
                            <label for="company">Company legal name</label>
                            <input id="company" name="company" type="text" value="<?= h($state['company'] ?? ($_POST['company'] ?? '')) ?>">
                            <div class="hint">Printed on invoices.</div>
                        </div>
                        <div>
                            <label for="currency">Currency</label>
                            <select id="currency" name="currency">
                                <?php
                                $selectedCurrency = (string) ($state['currency'] ?? ($_POST['currency'] ?? 'INR'));
                                foreach (['INR', 'USD', 'EUR', 'GBP', 'AED', 'SGD', 'AUD', 'CAD'] as $code): ?>
                                    <option value="<?= h($code) ?>" <?= $code === $selectedCurrency ? 'selected' : '' ?>><?= h($code) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="support_email">Support email</label>
                            <input id="support_email" name="support_email" type="email" value="<?= h($state['support_email'] ?? ($_POST['support_email'] ?? ($state['email'] ?? ''))) ?>">
                        </div>
                    </div>
                    <div class="actions">
                        <a class="btn ghost" href="?step=3">Back</a>
                        <button class="btn" type="submit">Continue</button>
                    </div>
                </form>

            <?php elseif ($step === 5): ?>
                <h2>Email delivery</h2>
                <p class="lede">
                    Transactional email carries invoices, verification links and hosting details. SMTP is strongly
                    recommended over PHP <code>mail()</code>. You can change all of this later in Admin &rarr; Settings &rarr; Email.
                </p>
                <form method="post">
                    <input type="hidden" name="_token" value="<?= h($token) ?>">
                    <input type="hidden" name="step" value="5">
                    <div class="grid">
                        <div>
                            <label for="smtp_mailer">Transport</label>
                            <select id="smtp_mailer" name="smtp_mailer">
                                <option value="smtp" <?= ($state['smtp_mailer'] ?? 'smtp') === 'smtp' ? 'selected' : '' ?>>SMTP (recommended)</option>
                                <option value="mail" <?= ($state['smtp_mailer'] ?? '') === 'mail' ? 'selected' : '' ?>>PHP mail()</option>
                            </select>
                        </div>
                        <div>
                            <label for="smtp_encryption">Encryption</label>
                            <select id="smtp_encryption" name="smtp_encryption">
                                <?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'None'] as $value => $label): ?>
                                    <option value="<?= h($value) ?>" <?= ($state['smtp_encryption'] ?? 'tls') === $value ? 'selected' : '' ?>><?= h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="smtp_host">SMTP host</label>
                            <input id="smtp_host" name="smtp_host" type="text" value="<?= h($state['smtp_host'] ?? '') ?>" placeholder="smtp.example.com">
                        </div>
                        <div>
                            <label for="smtp_port">SMTP port</label>
                            <input id="smtp_port" name="smtp_port" type="number" value="<?= h($state['smtp_port'] ?? 587) ?>">
                        </div>
                        <div>
                            <label for="smtp_username">SMTP username</label>
                            <input id="smtp_username" name="smtp_username" type="text" value="<?= h($state['smtp_username'] ?? '') ?>" autocomplete="off">
                        </div>
                        <div>
                            <label for="smtp_password">SMTP password</label>
                            <input id="smtp_password" name="smtp_password" type="password" autocomplete="new-password">
                            <div class="hint">Encrypted with the application key before it is stored.</div>
                        </div>
                        <div>
                            <label for="from_email">From email</label>
                            <input id="from_email" name="from_email" type="email" value="<?= h($state['from_email'] ?? '') ?>" placeholder="no-reply@example.com">
                        </div>
                        <div>
                            <label for="from_name">From name</label>
                            <input id="from_name" name="from_name" type="text" value="<?= h($state['from_name'] ?? ($state['site_name'] ?? 'HostFlow')) ?>">
                        </div>
                    </div>
                    <div class="actions">
                        <a class="btn ghost" href="?step=4">Back</a>
                        <button class="btn" type="submit">Continue</button>
                    </div>
                </form>

            <?php elseif ($step === 6 && $done): ?>
                <h2>Installation complete</h2>
                <div class="alert ok">
                    HostFlow is installed. Sign in with <strong><?= h($result['email'] ?? '') ?></strong> to finish configuring
                    servers, products and payment gateways.
                </div>
                <div class="alert bad">
                    <strong>Do this now:</strong>
                    <ul>
                        <li>Delete the <code>install/</code> directory from the server.</li>
                        <li>Confirm <code>config/config.php</code> is not publicly readable (the bundled <code>.htaccess</code> blocks it).</li>
                        <li>Add the cron entries below - billing, provisioning and email delivery depend on them.</li>
                    </ul>
                </div>

                <h3 style="font-size:15px;margin:22px 0 8px">Cron jobs</h3>
                <p class="detail" style="margin:0 0 8px">
                    Add these with the PHP CLI binary your host provides (often <code>/usr/local/bin/php</code> on cPanel).
                </p>
<pre>*/5 * * * * php <?= h(BASE_PATH) ?>/cron/provisioning.php >/dev/null 2>&amp;1
*/5 * * * * php <?= h(BASE_PATH) ?>/cron/email_queue.php  >/dev/null 2>&amp;1
15 2  * * * php <?= h(BASE_PATH) ?>/cron/billing.php      >/dev/null 2>&amp;1
30 2  * * * php <?= h(BASE_PATH) ?>/cron/suspension.php   >/dev/null 2>&amp;1
45 2  * * * php <?= h(BASE_PATH) ?>/cron/termination.php  >/dev/null 2>&amp;1
0  3  * * * php <?= h(BASE_PATH) ?>/cron/notifications.php >/dev/null 2>&amp;1
30 3  * * * php <?= h(BASE_PATH) ?>/cron/cleanup.php      >/dev/null 2>&amp;1</pre>

                <p class="detail">
                    If shell cron is unavailable, an HTTP trigger is available with the generated key:
                    <code><?= h($result['app_url'] ?? '') ?>/cron/run?job=billing&amp;key=<?= h($result['cron_key'] ?? '') ?></code>
                    (the key also lives in <code>config/config.php</code> under <code>cron.http_key</code>).
                </p>

                <div class="actions">
                    <span></span>
                    <a class="btn" href="<?= h(($result['app_url'] ?? '..') . '/login') ?>">Sign in to the admin panel</a>
                </div>

            <?php else: ?>
                <h2>Review &amp; install</h2>
                <p class="lede">Confirm the details below. The configuration file is written and the administrator account is created when you continue.</p>
                <table class="kv">
                    <tr><td>Application URL</td><td><?= h($state['app_url'] ?? '') ?></td></tr>
                    <tr><td>Site name</td><td><?= h($state['site_name'] ?? '') ?></td></tr>
                    <tr><td>Currency</td><td><?= h($state['currency'] ?? '') ?></td></tr>
                    <tr><td>Database</td><td><?= h(($state['db_user'] ?? '') . '@' . ($state['db_host'] ?? '') . ':' . ($state['db_port'] ?? '') . '/' . ($state['db_name'] ?? '')) ?></td></tr>
                    <tr><td>Administrator</td><td><?= h(trim(($state['first_name'] ?? '') . ' ' . ($state['last_name'] ?? '')) . ' <' . ($state['email'] ?? '') . '>') ?></td></tr>
                    <tr><td>Mail transport</td><td><?= h(($state['smtp_mailer'] ?? 'smtp') === 'smtp' ? 'SMTP ' . ($state['smtp_host'] ?? '(not set)') : 'PHP mail()') ?></td></tr>
                </table>
                <div class="alert info">
                    A fresh 32-byte encryption key is generated now and written to <code>config/config.php</code>.
                    It protects CyberPanel and gateway credentials - back it up with your database, because changing it
                    makes stored secrets unreadable.
                </div>
                <form method="post" class="actions">
                    <input type="hidden" name="_token" value="<?= h($token) ?>">
                    <input type="hidden" name="step" value="6">
                    <a class="btn ghost" href="?step=5">Back</a>
                    <button class="btn" type="submit">Install HostFlow</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <p style="text-align:center;color:#a5b4fc;font-size:12.5px;margin-top:18px">
        HostFlow &middot; PHP <?= h(PHP_VERSION) ?>
    </p>
</div>
</body>
</html>
