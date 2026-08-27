<?php
/**
 * @var array<string,mixed>       $service
 * @var list<array<string,mixed>> $invoices
 * @var list<array<string,mixed>> $logs
 * @var list<string>              $nameservers
 * @var string                    $panelUrl
 */
$serviceId  = (int) $service['id'];
$isActive   = (string) $service['status'] === 'active';
$isPending  = in_array((string) $service['status'], ['pending', 'provisioning'], true);
$hasFailed  = (string) $service['provisioning_status'] === 'failed' || (string) $service['status'] === 'failed';
$specs      = [
    'Disk space'     => (string) ($service['disk_limit'] ?? ''),
    'Bandwidth'      => (string) ($service['bandwidth_limit'] ?? ''),
    'Databases'      => (string) ($service['databases_limit'] ?? ''),
    'Email accounts' => (string) ($service['email_accounts'] ?? ''),
    'FTP accounts'   => (string) ($service['ftp_accounts'] ?? ''),
];
?>
<p class="small"><a href="<?= e(url('/client/services')) ?>">&larr; All services</a></p>

<?php if ($isPending): ?>
    <div class="alert alert--info">
        <strong>Your hosting is being set up.</strong>
        Your payment is confirmed and the account is being created on our server. This usually finishes within a few
        minutes - you will get an email as soon as it is live. Nothing further is needed from you.
    </div>
<?php elseif ($hasFailed): ?>
    <div class="alert alert--warning">
        <strong>Activation is taking longer than usual.</strong>
        Your payment is safe and our system keeps retrying automatically. Our team has been alerted and will step in if
        needed. <a href="<?= e(url('/client/tickets/new')) ?>">Open a ticket</a> if you would like an update.
    </div>
<?php elseif ((string) $service['status'] === 'suspended'): ?>
    <div class="alert alert--error">
        <strong>This service is suspended.</strong>
        <?= e((string) ($service['suspend_reason'] ?? 'Please contact support.')) ?>
        Your files and databases are intact and are restored as soon as any outstanding balance is cleared.
    </div>
<?php endif; ?>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div>
        <div class="card">
            <div class="card__head">
                <h2><?= e((string) $service['domain']) ?></h2>
                <span class="badge badge--<?= e(status_badge((string) $service['status'])) ?>">
                    <?= e(human_status((string) $service['status'])) ?>
                </span>
                <div class="grow"></div>
                <?php if ($isActive && $panelUrl !== ''): ?>
                    <a class="btn btn--sm" href="<?= e($panelUrl) ?>" target="_blank" rel="noopener noreferrer">
                        Open control panel
                    </a>
                <?php endif; ?>
            </div>
            <div class="card__body">
                <table class="kv">
                    <tbody>
                    <tr><th>Plan</th><td><?= e((string) ($service['product_name'] ?? '')) ?></td></tr>
                    <tr><th>Domain</th><td><?= e((string) $service['domain']) ?></td></tr>
                    <tr><th>Billing cycle</th><td><?= e(cycle_label((string) $service['billing_cycle'])) ?></td></tr>
                    <tr><th>Recurring amount</th><td><?= e(money((float) $service['amount'], (string) $service['currency'])) ?></td></tr>
                    <tr><th>Registered</th><td><?= e(format_date((string) ($service['registration_date'] ?? ''))) ?></td></tr>
                    <tr><th>Next due date</th><td><?= e(format_date((string) ($service['next_due_date'] ?? ''))) ?></td></tr>
                    <?php if (($service['expiry_date'] ?? '') !== ''): ?>
                        <tr><th>Term ends</th><td><?= e(format_date((string) $service['expiry_date'])) ?></td></tr>
                    <?php endif; ?>
                    <?php if (($service['username'] ?? '') !== ''): ?>
                        <tr>
                            <th>Control panel user</th>
                            <td>
                                <code><?= e((string) $service['username']) ?></code>
                                <button class="btn--link tiny" type="button" data-copy="<?= e((string) $service['username']) ?>">Copy</button>
                            </td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <th>Auto renewal</th>
                        <td>
                            <?= (int) $service['auto_renew'] === 1
                                ? '<span class="badge badge--success">On</span>'
                                : '<span class="badge badge--muted">Off</span>' ?>
                        </td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($isActive && ($service['username'] ?? '') !== ''): ?>
            <div class="card">
                <div class="card__head"><h3>Control panel access</h3></div>
                <div class="card__body">
                    <p class="small muted">
                        We never email passwords. Reveal your initial password below, then change it inside the control
                        panel after your first sign-in.
                    </p>
                    <table class="kv">
                        <tbody>
                        <tr><th>Panel URL</th><td><a href="<?= e($panelUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e($panelUrl) ?></a></td></tr>
                        <tr><th>Username</th><td><code><?= e((string) $service['username']) ?></code></td></tr>
                        <tr>
                            <th>Password</th>
                            <td>
                                <button class="btn btn--ghost btn--sm" type="button"
                                        data-reveal-url="<?= e(url('/client/services/' . $serviceId . '/password')) ?>"
                                        data-reveal-target="#panel-password">Reveal password</button>
                                <div class="secret hidden mt-1">
                                    <code id="panel-password"></code>
                                    <button class="btn--link tiny" type="button" data-copy-target="#panel-password">Copy</button>
                                </div>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card__head"><h3>Invoices for this service</h3></div>
            <div class="card__body card__body--flush">
                <?php if ($invoices === []): ?>
                    <div class="empty" style="padding:2rem"><p class="mb-0">No invoices yet for this service.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead>
                            <tr><th>Invoice</th><th>Due</th><th class="right">Total</th><th>Status</th><th class="actions"></th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($invoices as $invoice): ?>
                                <tr>
                                    <td data-label="Invoice"><?= e((string) $invoice['invoice_number']) ?></td>
                                    <td data-label="Due"><?= e(format_date((string) $invoice['due_date'])) ?></td>
                                    <td data-label="Total" class="right"><?= e(money((float) $invoice['total'], (string) $invoice['currency'])) ?></td>
                                    <td data-label="Status">
                                        <span class="badge badge--<?= e(status_badge((string) $invoice['status'])) ?>">
                                            <?= e(human_status((string) $invoice['status'])) ?>
                                        </span>
                                    </td>
                                    <td class="actions" data-label="">
                                        <a class="btn btn--sm btn--ghost" href="<?= e(url('/client/invoices/' . (int) $invoice['id'])) ?>">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($logs !== []): ?>
            <div class="card">
                <div class="card__head"><h3>Service history</h3></div>
                <div class="card__body">
                    <ul class="timeline">
                        <?php foreach ($logs as $log): ?>
                            <li class="is-<?= e((string) $log['status']) ?>">
                                <span class="timeline__time"><?= e(format_date((string) $log['created_at'], true)) ?> UTC</span>
                                <span class="timeline__text"><?= e((string) $log['message']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <?php if ($nameservers !== []): ?>
            <div class="card">
                <div class="card__head"><h3>Point your domain here</h3></div>
                <div class="card__body">
                    <p class="small muted">Set these nameservers at your domain registrar.</p>
                    <?php foreach ($nameservers as $index => $nameserver): ?>
                        <div class="secret mb-1">
                            <span class="tiny muted">NS<?= e((string) ($index + 1)) ?></span>
                            <code><?= e($nameserver) ?></code>
                            <button class="btn--link tiny" type="button" data-copy="<?= e($nameserver) ?>">Copy</button>
                        </div>
                    <?php endforeach; ?>
                    <?php if (($service['server_ip'] ?? '') !== ''): ?>
                        <p class="hint">
                            Prefer an A record? Point your domain at <code><?= e((string) $service['server_ip']) ?></code>.
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($specs !== []): ?>
            <div class="card">
                <div class="card__head"><h3>Plan limits</h3></div>
                <div class="card__body">
                    <table class="kv">
                        <tbody>
                        <?php foreach ($specs as $label => $value): ?>
                            <?php if ($value === '') { continue; } ?>
                            <tr><th><?= e($label) ?></th><td><?= e($value) ?></td></tr>
                        <?php endforeach; ?>
                        <tr><th>Free SSL</th><td><?= (int) ($service['ssl_included'] ?? 1) === 1 ? 'Included' : 'Not included' ?></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card__head"><h3>Manage</h3></div>
            <div class="card__body">
                <?php if ((string) $service['billing_cycle'] !== 'onetime'
                          && !in_array((string) $service['status'], ['terminated', 'cancelled'], true)): ?>
                    <form method="post" action="<?= e(url('/client/services/' . $serviceId . '/auto-renew')) ?>" class="mb-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="auto_renew" value="<?= (int) $service['auto_renew'] === 1 ? '0' : '1' ?>">
                        <button class="btn btn--ghost btn--block btn--sm" type="submit"
                                data-confirm="<?= (int) $service['auto_renew'] === 1
                                    ? 'Turn auto renewal off? Your service will stop at the end of the current term.'
                                    : 'Turn auto renewal on?' ?>">
                            <?= (int) $service['auto_renew'] === 1 ? 'Turn off auto renewal' : 'Turn on auto renewal' ?>
                        </button>
                    </form>
                <?php endif; ?>

                <a class="btn btn--ghost btn--block btn--sm mb-2" href="<?= e(url('/client/tickets/new')) ?>">
                    Get help with this service
                </a>

                <?php if (!in_array((string) $service['status'], ['terminated', 'cancelled'], true)): ?>
                    <button class="btn btn--danger btn--block btn--sm" type="button" data-modal-open="cancel-service">
                        Request cancellation
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="modal" id="cancel-service">
    <div class="modal__mask"></div>
    <div class="modal__panel">
        <form method="post" action="<?= e(url('/client/services/' . $serviceId . '/cancel')) ?>">
            <?= csrf_field() ?>
            <div class="modal__head">
                <h3>Request cancellation</h3>
                <button class="modal__close" type="button" data-modal-close>&times;</button>
            </div>
            <div class="modal__body">
                <p class="small">
                    We will turn off auto renewal immediately and pass your request to our team. Your service stays
                    online until the end of the current term - nothing is deleted right away.
                </p>
                <div class="field">
                    <label for="cancel-reason">Why are you cancelling? <span class="req">*</span></label>
                    <textarea id="cancel-reason" name="reason" rows="4" maxlength="500" required
                              placeholder="Tell us what went wrong or what you are moving to."></textarea>
                </div>
            </div>
            <div class="modal__foot">
                <button class="btn btn--ghost" type="button" data-modal-close>Keep my service</button>
                <button class="btn btn--danger" type="submit">Send request</button>
            </div>
        </form>
    </div>
</div>

<style>
    @media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }
</style>
