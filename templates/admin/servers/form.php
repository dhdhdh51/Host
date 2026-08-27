<?php
/**
 * @var array<string,mixed>|null $server
 * @var array<string,bool>       $credentials
 * @var string|null              $apiBaseUrl
 * @var int|null                 $liveAccounts
 */
$isNew  = $server === null;
$action = $isNew ? url('/admin/servers') : url('/admin/servers/' . (int) $server['id']);

$value = static function (string $key, mixed $default = '') use ($server): string {
    $old = old($key, null);
    if ($old !== null && $old !== '') {
        return (string) $old;
    }

    return (string) ($server[$key] ?? $default);
};
$checked = static function (string $key, bool $default) use ($server, $isNew): bool {
    return $isNew ? $default : (int) ($server[$key] ?? 0) === 1;
};
?>
<p class="small"><a href="<?= e(url('/admin/servers')) ?>">&larr; All servers</a></p>

<?php if (!$isNew && (string) $server['last_status'] !== 'unknown'): ?>
    <div class="alert alert--<?= (string) $server['last_status'] === 'online' ? 'success' : 'error' ?>">
        <strong>Last API check: <?= e(human_status((string) $server['last_status'])) ?></strong>
        (<?= e(format_date((string) ($server['last_status_at'] ?? ''), true)) ?> UTC)
        <?php if (($server['last_status_message'] ?? '') !== ''): ?>
            <div class="small"><?= e((string) $server['last_status_message']) ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>">
    <?= csrf_field() ?>

    <div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);align-items:start" class="cart-grid">
        <div>
            <div class="card">
                <div class="card__head"><h2><?= $isNew ? 'Add a CyberPanel server' : e((string) $server['name']) ?></h2></div>
                <div class="card__body">
                    <div class="form-grid">
                        <div class="field">
                            <label for="name">Server name <span class="req">*</span></label>
                            <input id="name" name="name" type="text" maxlength="120" required value="<?= e($value('name')) ?>"
                                   placeholder="web1-mumbai">
                            <div class="hint">Internal label. Customers never see it.</div>
                        </div>
                        <div class="field">
                            <label for="status">Status <span class="req">*</span></label>
                            <select id="status" name="status" required>
                                <?php foreach (['active' => 'Active - accepts new accounts', 'inactive' => 'Inactive - no new accounts', 'maintenance' => 'Maintenance'] as $key => $label): ?>
                                    <option value="<?= e($key) ?>" <?= $value('status', 'active') === $key ? 'selected' : '' ?>>
                                        <?= e($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="hostname">Hostname <span class="req">*</span></label>
                            <input id="hostname" name="hostname" type="text" maxlength="190" required
                                   value="<?= e($value('hostname')) ?>" placeholder="srv1.example.com">
                        </div>
                        <div class="field">
                            <label for="ip_address">IP address <span class="req">*</span></label>
                            <input id="ip_address" name="ip_address" type="text" maxlength="45" required
                                   value="<?= e($value('ip_address')) ?>" placeholder="203.0.113.10">
                        </div>
                        <div class="field">
                            <label for="port">API port <span class="req">*</span></label>
                            <input id="port" name="port" type="number" min="1" max="65535" required
                                   value="<?= e($value('port', '8090')) ?>">
                            <div class="hint">CyberPanel listens on 8090 by default.</div>
                        </div>
                        <div class="field">
                            <label for="api_endpoint">API endpoint override</label>
                            <input id="api_endpoint" name="api_endpoint" type="text" maxlength="255"
                                   value="<?= e($value('api_endpoint')) ?>" placeholder="https://panel.example.com">
                            <div class="hint">Only needed behind a proxy. Leave empty to build it from the hostname and port.</div>
                        </div>
                        <div class="field full">
                            <label for="panel_url">Customer control panel URL</label>
                            <input id="panel_url" name="panel_url" type="text" maxlength="255"
                                   value="<?= e($value('panel_url')) ?>" placeholder="https://panel.example.com:8090">
                            <div class="hint">Shown to customers as the "Open control panel" link. Never include credentials.</div>
                        </div>
                    </div>

                    <div class="switch-row">
                        <input id="ssl_enabled" name="ssl_enabled" type="checkbox" value="1" <?= $checked('ssl_enabled', true) ? 'checked' : '' ?>>
                        <div class="switch-row__text">
                            <strong>Use HTTPS for API calls</strong>
                            <span class="small muted">Keep this on. CyberPanel serves its API over HTTPS.</span>
                        </div>
                    </div>
                    <div class="switch-row">
                        <input id="verify_ssl" name="verify_ssl" type="checkbox" value="1" <?= $checked('verify_ssl', false) ? 'checked' : '' ?>>
                        <div class="switch-row__text">
                            <strong>Verify the TLS certificate</strong>
                            <span class="small muted">
                                Leave off for the self-signed certificate CyberPanel ships with; turn on once you install a
                                trusted certificate on port 8090.
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card__head"><h3>API credentials</h3></div>
                <div class="card__body">
                    <div class="alert alert--info">
                        Credentials are encrypted with the application key before storage and are never shown again or sent
                        to the customer panel. Enable API access in CyberPanel under <strong>Users &rarr; API Access</strong>
                        for this account first.
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label for="api_username">CyberPanel admin username <span class="req">*</span></label>
                            <input id="api_username" name="api_username" type="text" maxlength="120" required
                                   value="<?= e($value('api_username', 'admin')) ?>" autocomplete="off">
                        </div>
                        <div class="field">
                            <label for="api_password">
                                CyberPanel admin password
                                <?php if ($credentials['api_password']): ?>
                                    <span class="badge badge--success">Stored</span>
                                <?php endif; ?>
                            </label>
                            <input id="api_password" name="api_password" type="password" autocomplete="new-password"
                                   placeholder="<?= $credentials['api_password'] ? 'Leave blank to keep the stored password' : 'Required for website management' ?>">
                            <div class="hint">Used by the legacy REST API for creating, suspending and deleting websites.</div>
                            <?php if ($credentials['api_password']): ?>
                                <div class="check mt-1">
                                    <input id="remove_api_password" name="remove_api_password" type="checkbox" value="1">
                                    <label for="remove_api_password">Remove the stored password</label>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="field full">
                            <label for="api_token">
                                CyberPanel API token
                                <?php if ($credentials['api_token']): ?>
                                    <span class="badge badge--success">Stored</span>
                                <?php endif; ?>
                            </label>
                            <input id="api_token" name="api_token" type="password" autocomplete="new-password"
                                   placeholder="<?= $credentials['api_token'] ? 'Leave blank to keep the stored token' : 'Basic cp_api_v1_...' ?>">
                            <div class="hint">
                                Optional but recommended: the Cloud API needs it for SSL issuance, database and email
                                creation and status verification. Copy it from the CyberPanel administrator record
                                (see CYBERPANEL_SETUP.md).
                            </div>
                            <?php if ($credentials['api_token']): ?>
                                <div class="check mt-1">
                                    <input id="remove_api_token" name="remove_api_token" type="checkbox" value="1">
                                    <label for="remove_api_token">Remove the stored token</label>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card__head"><h3>Nameservers &amp; notes</h3></div>
                <div class="card__body">
                    <p class="small muted">Shown to customers so they can point their domain at this server.</p>
                    <div class="form-grid">
                        <?php foreach ([1, 2, 3, 4] as $index): ?>
                            <div class="field">
                                <label for="ns<?= e((string) $index) ?>">Nameserver <?= e((string) $index) ?></label>
                                <input id="ns<?= e((string) $index) ?>" name="nameserver<?= e((string) $index) ?>" type="text"
                                       maxlength="190" value="<?= e($value('nameserver' . $index)) ?>"
                                       placeholder="ns<?= e((string) $index) ?>.example.com">
                            </div>
                        <?php endforeach; ?>
                        <div class="field full">
                            <label for="notes">Internal notes</label>
                            <textarea id="notes" name="notes" rows="3" maxlength="5000"><?= e($value('notes')) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div>
            <div class="card">
                <div class="card__head"><h3>Capacity</h3></div>
                <div class="card__body">
                    <div class="field">
                        <label for="max_accounts">Maximum accounts</label>
                        <input id="max_accounts" name="max_accounts" type="number" min="0"
                               value="<?= e($value('max_accounts', '0')) ?>">
                        <div class="hint">0 means unlimited. Servers with a limit are filled before unlimited ones.</div>
                    </div>
                    <?php if (!$isNew): ?>
                        <table class="kv">
                            <tbody>
                            <tr><th>Live accounts</th><td><?= e((string) (int) ($liveAccounts ?? 0)) ?></td></tr>
                            <tr><th>API base URL</th><td class="small break"><code><?= e((string) ($apiBaseUrl ?? '')) ?></code></td></tr>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
                <div class="card__foot">
                    <button class="btn btn--block" type="submit"><?= $isNew ? 'Save server' : 'Save changes' ?></button>
                </div>
            </div>

            <?php if (!$isNew): ?>
                <div class="card">
                    <div class="card__head"><h3>Diagnostics</h3></div>
                    <div class="card__body">
                        <p class="small muted">
                            Test the connection after any credential change. Fetching packages shows the exact names to map
                            on your products.
                        </p>
                    </div>
                    <div class="card__foot btn-row">
                        <button class="btn btn--ghost btn--sm" type="submit" form="test-connection">Test connection</button>
                        <button class="btn btn--ghost btn--sm" type="submit" form="fetch-packages">Fetch packages</button>
                    </div>
                </div>

                <div class="card">
                    <div class="card__head"><h3>Danger zone</h3></div>
                    <div class="card__body">
                        <p class="small muted">
                            A server can only be deleted once no active or suspended service points at it.
                        </p>
                    </div>
                    <div class="card__foot">
                        <button class="btn btn--danger btn--sm btn--block" type="submit" form="delete-server">
                            Delete this server
                        </button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if (!$isNew): ?>
    <form method="post" id="test-connection" action="<?= e(url('/admin/servers/' . (int) $server['id'] . '/test')) ?>">
        <?= csrf_field() ?>
    </form>
    <form method="post" id="fetch-packages" action="<?= e(url('/admin/servers/' . (int) $server['id'] . '/packages')) ?>">
        <?= csrf_field() ?>
    </form>
    <form method="post" id="delete-server" action="<?= e(url('/admin/servers/' . (int) $server['id'] . '/delete')) ?>"
          data-confirm="Delete this server record? This does not touch the server itself.">
        <?= csrf_field() ?>
    </form>
<?php endif; ?>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
