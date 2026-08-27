<?php
/**
 * @var array<string,array{label:string,description:string}> $groups
 * @var string $group
 * @var string $groupLabel
 * @var string $groupHelp
 * @var list<array<string,mixed>> $settings
 * @var array<string,Modules\Payments\GatewayInterface> $gateways
 * @var list<string> $available
 * @var list<string> $cpActions
 * @var array<string,array<string,mixed>> $cpDefaults
 * @var string $webhookBase
 * @var bool   $isSuperAdmin
 */
$field = static fn (string $key): string => str_replace('.', '__', $key);
$locked = in_array($group, ['payment', 'pages', 'maintenance'], true) && !$isSuperAdmin;
?>
<div class="tabs">
    <?php foreach ($groups as $key => $meta): ?>
        <a class="<?= $group === $key ? 'is-active' : '' ?>" href="<?= e(url('/admin/settings/' . $key)) ?>"><?= e($meta['label']) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($locked): ?>
    <div class="alert alert--warning">Only a super administrator can change these settings. Fields are read-only.</div>
<?php endif; ?>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div class="card">
        <div class="card__head"><h2><?= e($groupLabel) ?></h2></div>
        <div class="card__body">
            <p class="small muted"><?= e($groupHelp) ?></p>

            <?php if ($settings === []): ?>
                <div class="empty" style="padding:2rem"><p class="mb-0">This group has no settings.</p></div>
            <?php else: ?>
                <form method="post" action="<?= e(url('/admin/settings/' . $group)) ?>">
                    <?= csrf_field() ?>
                    <?php foreach ($settings as $row): ?>
                        <?php
                        $key   = (string) $row['setting_key'];
                        $name  = $field($key);
                        $type  = (string) $row['value_type'];
                        $value = (string) ($row['setting_value'] ?? '');
                        $label = (string) ($row['label'] ?? $key);
                        $help  = (string) ($row['description'] ?? '');
                        $enc   = (int) $row['is_encrypted'] === 1;
                        ?>
                        <?php if ($type === 'boolean'): ?>
                            <div class="switch-row">
                                <input id="<?= e($name) ?>" name="<?= e($name) ?>" type="checkbox" value="1"
                                    <?= in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true) ? 'checked' : '' ?>
                                    <?= $locked ? 'disabled' : '' ?>>
                                <div class="switch-row__text">
                                    <strong><?= e($label) ?></strong>
                                    <?php if ($help !== ''): ?><span class="small muted"><?= e($help) ?></span><?php endif; ?>
                                    <div class="tiny muted"><code><?= e($key) ?></code></div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="field">
                                <label for="<?= e($name) ?>">
                                    <?= e($label) ?>
                                    <?php if ($enc): ?><span class="badge badge--muted">Encrypted</span><?php endif; ?>
                                </label>
                                <?php if ($type === 'text' || $type === 'json'): ?>
                                    <textarea id="<?= e($name) ?>" name="<?= e($name) ?>"
                                              rows="<?= $type === 'json' ? 6 : 4 ?>"
                                              <?= $locked ? 'readonly' : '' ?>
                                              <?= $type === 'json' ? 'class="mono" spellcheck="false"' : '' ?>><?= e($value) ?></textarea>
                                <?php else: ?>
                                    <input id="<?= e($name) ?>" name="<?= e($name) ?>"
                                           type="<?= $enc ? 'password' : ($type === 'integer' || $type === 'decimal' ? 'number' : 'text') ?>"
                                           <?= $type === 'decimal' ? 'step="0.01"' : '' ?>
                                           value="<?= e($value) ?>" <?= $locked ? 'readonly' : '' ?>
                                           autocomplete="off">
                                <?php endif; ?>
                                <?php if ($help !== ''): ?><div class="hint"><?= e($help) ?></div><?php endif; ?>
                                <?php if ($enc): ?>
                                    <div class="hint">Leave the masked value untouched to keep the stored secret.</div>
                                <?php endif; ?>
                                <div class="tiny muted"><code><?= e($key) ?></code></div>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>

                    <?php if (!$locked): ?>
                        <button class="btn" type="submit">Save <?= e(strtolower($groupLabel)) ?> settings</button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <?php if ($group === 'smtp'): ?>
            <div class="card">
                <div class="card__head"><h3>Send a test email</h3></div>
                <div class="card__body">
                    <p class="small muted">Delivered immediately (bypassing the queue) so you see the real SMTP error.</p>
                    <form method="post" action="<?= e(url('/admin/settings/email/test')) ?>">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label for="test_email">Recipient <span class="req">*</span></label>
                            <input id="test_email" name="test_email" type="email" required>
                        </div>
                        <button class="btn btn--ghost btn--block btn--sm" type="submit">Send test</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($group === 'payment'): ?>
            <div class="card">
                <div class="card__head"><h3>Webhook URLs</h3></div>
                <div class="card__body">
                    <p class="small muted">
                        Paste these into each gateway dashboard. They are the only way a payment is confirmed - never rely
                        on the browser redirect.
                    </p>
                    <?php foreach (['razorpay', 'payu', 'cashfree'] as $key): ?>
                        <div class="secret mb-1">
                            <span class="tiny muted"><?= e(ucfirst($key)) ?></span>
                            <code style="font-size:.75rem"><?= e($webhookBase . '/' . $key) ?></code>
                            <button class="btn--link tiny" type="button" data-copy="<?= e($webhookBase . '/' . $key) ?>">Copy</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="card">
                <div class="card__head"><h3>Gateway status</h3></div>
                <div class="card__body">
                    <table class="kv">
                        <tbody>
                        <?php foreach ($gateways as $key => $gateway): ?>
                            <tr>
                                <th><?= e($gateway->label()) ?><div class="tiny muted"><code><?= e($key) ?></code></div></th>
                                <td class="right">
                                    <?php if (in_array($key, $available, true)): ?>
                                        <span class="badge badge--success">Ready</span>
                                    <?php elseif ($gateway->isEnabled()): ?>
                                        <span class="badge badge--warning">Enabled, not configured</span>
                                    <?php else: ?>
                                        <span class="badge badge--muted">Disabled</span>
                                    <?php endif; ?>
                                    <?php if ($gateway->supportsRefund()): ?>
                                        <div class="tiny muted">API refunds available</div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($group === 'cyberpanel'): ?>
            <div class="card">
                <div class="card__head"><h3>Endpoint overrides</h3></div>
                <div class="card__body">
                    <p class="small muted">
                        The <code>cyberpanel.endpoints</code> field accepts JSON for CyberPanel builds that renamed an
                        action. Example:
                    </p>
                    <pre style="font-size:.7rem">{
  "create_website": "createWebsite",
  "issue_ssl": { "path": "issueSSL", "success_key": "SSL" }
}</pre>
                    <p class="small muted">Known actions and their shipped defaults:</p>
                    <div style="max-height:260px;overflow-y:auto">
                        <table class="kv">
                            <tbody>
                            <?php foreach ($cpActions as $action): ?>
                                <?php $spec = $cpDefaults[$action] ?? []; ?>
                                <tr>
                                    <th class="small"><code><?= e($action) ?></code></th>
                                    <td class="small right">
                                        <code><?= e((string) ($spec['path'] ?? '')) ?></code>
                                        <div class="tiny muted"><?= e((string) ($spec['surface'] ?? '')) ?></div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($group === 'automation'): ?>
            <div class="card">
                <div class="card__head"><h3>How the timeline works</h3></div>
                <div class="card__body small">
                    <ul style="padding-left:1.1rem;margin:0">
                        <li>A renewal invoice is raised <strong>N days before</strong> the due date.</li>
                        <li>Reminders go out on each day in the reminder schedule (e.g. 7, 3, 1).</li>
                        <li>The invoice is flagged overdue after the overdue delay.</li>
                        <li>Suspension is queued after suspend days (plus any grace period).</li>
                        <li>Termination is queued after terminate days - <strong>off by default</strong>, because it deletes data.</li>
                    </ul>
                    <p class="mt-2 mb-0 muted">All of this runs from cron. Check Cron history if timings look wrong.</p>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($group === 'maintenance'): ?>
            <div class="card">
                <div class="card__head"><h3>Bypass link</h3></div>
                <div class="card__body">
                    <p class="small muted">
                        With maintenance mode on, customers see a branded notice. Staff always keep access, and this link
                        lets anyone in before signing in.
                    </p>
                    <?php $bypass = (string) setting('maintenance.bypass_key', ''); ?>
                    <?php if ($bypass !== ''): ?>
                        <div class="secret">
                            <code style="font-size:.72rem"><?= e(url('/?bypass=' . $bypass)) ?></code>
                            <button class="btn--link tiny" type="button" data-copy="<?= e(url('/?bypass=' . $bypass)) ?>">Copy</button>
                        </div>
                    <?php else: ?>
                        <p class="small mb-0">Set a bypass key above to generate a link.</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($group === 'pages'): ?>
            <div class="card">
                <div class="card__head"><h3>About these fields</h3></div>
                <div class="card__body small muted">
                    Content is rendered as raw HTML on the public pages, so only a super administrator can edit it.
                    Leaving a page empty shows a placeholder inviting visitors to contact you rather than a broken page.
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
