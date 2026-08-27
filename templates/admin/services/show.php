<?php
/**
 * @var array<string,mixed>       $service
 * @var list<array<string,mixed>> $logs
 * @var list<array<string,mixed>> $invoices
 * @var list<array<string,mixed>> $jobs
 * @var list<array<string,mixed>> $servers
 * @var array<string,string>      $cycles
 * @var string                    $panelPassword
 * @var bool                      $canManage
 */
$serviceId  = (int) $service['id'];
$isTerminal = in_array((string) $service['status'], ['terminated', 'cancelled'], true);
?>
<p class="small"><a href="<?= e(url('/admin/services')) ?>">&larr; All services</a></p>

<?php if ((string) $service['provisioning_status'] === 'failed'): ?>
    <div class="alert alert--error">
        <strong>Provisioning failed.</strong>
        <?= e((string) ($service['last_error'] ?? 'No error was recorded.')) ?>
        <div class="small mt-1">
            The customer's payment is unaffected. Fix the cause, then use <strong>Retry provisioning</strong>.
        </div>
    </div>
<?php endif; ?>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div>
        <div class="card">
            <div class="card__head">
                <div>
                    <h2 style="margin-bottom:.1rem"><?= e((string) $service['domain']) ?></h2>
                    <div class="small muted">
                        <a href="<?= e(url('/admin/customers/' . (int) $service['user_id'])) ?>">
                            <?= e(trim(((string) $service['first_name']) . ' ' . ((string) $service['last_name']))) ?>
                        </a>
                        &middot; <?= e((string) $service['customer_email']) ?>
                    </div>
                </div>
                <div class="grow"></div>
                <span class="badge badge--<?= e(status_badge((string) $service['status'])) ?>">
                    <?= e(human_status((string) $service['status'])) ?>
                </span>
                <span class="badge badge--<?= e(status_badge((string) $service['provisioning_status'])) ?>">
                    Setup: <?= e(human_status((string) $service['provisioning_status'])) ?>
                </span>
            </div>
            <div class="card__body">
                <table class="kv">
                    <tbody>
                    <tr><th>Product</th><td><?= e((string) ($service['product_name'] ?? '—')) ?></td></tr>
                    <tr><th>CyberPanel package</th>
                        <td>
                            <?php if (($service['cyberpanel_package'] ?? '') !== ''): ?>
                                <code><?= e((string) $service['cyberpanel_package']) ?></code>
                            <?php else: ?>
                                <span class="badge badge--danger">Not set</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr><th>Server</th>
                        <td>
                            <?php if (($service['server_name'] ?? '') !== ''): ?>
                                <a href="<?= e(url('/admin/servers/' . (int) $service['server_id'])) ?>"><?= e((string) $service['server_name']) ?></a>
                                <div class="tiny muted"><?= e((string) ($service['server_hostname'] ?? '')) ?> &middot; <?= e((string) ($service['server_ip'] ?? '')) ?></div>
                            <?php else: ?>
                                <span class="badge badge--warning">Unassigned</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr><th>Panel username</th>
                        <td>
                            <?php if (($service['username'] ?? '') !== ''): ?>
                                <code><?= e((string) $service['username']) ?></code>
                            <?php else: ?>
                                <span class="muted">Not created yet</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php if ($canManage && $panelPassword !== ''): ?>
                        <tr>
                            <th>Panel password</th>
                            <td>
                                <button class="btn btn--ghost btn--sm" type="button"
                                        onclick="document.getElementById('svc-pass').classList.toggle('hidden');this.remove();">
                                    Reveal
                                </button>
                                <div class="secret hidden" id="svc-pass">
                                    <code><?= e($panelPassword) ?></code>
                                    <button class="btn--link tiny" type="button" data-copy="<?= e($panelPassword) ?>">Copy</button>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                    <tr><th>Remote website id</th><td class="small"><?= e((string) ($service['remote_website_id'] ?? '—')) ?></td></tr>
                    <tr><th>Billing cycle</th><td><?= e(cycle_label((string) $service['billing_cycle'])) ?></td></tr>
                    <tr><th>Recurring amount</th><td><?= e(money((float) $service['amount'], (string) $service['currency'])) ?></td></tr>
                    <tr><th>Setup fee charged</th><td><?= e(money((float) $service['setup_fee'], (string) $service['currency'])) ?></td></tr>
                    <tr><th>Registered</th><td><?= e(format_date((string) ($service['registration_date'] ?? ''))) ?></td></tr>
                    <tr><th>Next due date</th><td><?= e(format_date((string) ($service['next_due_date'] ?? ''))) ?></td></tr>
                    <tr><th>Auto renew</th>
                        <td><?= (int) $service['auto_renew'] === 1 ? '<span class="badge badge--success">On</span>' : '<span class="badge badge--muted">Off</span>' ?></td>
                    </tr>
                    <tr><th>Last API sync</th><td><?= e(format_date((string) ($service['last_api_sync_at'] ?? ''), true)) ?></td></tr>
                    <?php if (($service['suspend_reason'] ?? '') !== ''): ?>
                        <tr><th>Suspend reason</th><td class="small"><?= e((string) $service['suspend_reason']) ?></td></tr>
                    <?php endif; ?>
                    <?php if (($service['cancellation_reason'] ?? '') !== ''): ?>
                        <tr><th>Cancellation reason</th><td class="small"><?= e((string) $service['cancellation_reason']) ?></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($canManage): ?>
            <div class="card">
                <div class="card__head"><h3>Edit service</h3></div>
                <div class="card__body">
                    <form method="post" action="<?= e(url('/admin/services/' . $serviceId)) ?>">
                        <?= csrf_field() ?>
                        <div class="form-grid">
                            <div class="field">
                                <label for="domain">Domain</label>
                                <input id="domain" name="domain" type="text" maxlength="190"
                                       value="<?= e((string) $service['domain']) ?>"
                                    <?= (string) $service['provisioning_status'] === 'completed' ? 'readonly' : '' ?>>
                                <div class="hint">
                                    <?= (string) $service['provisioning_status'] === 'completed'
                                        ? 'Locked: the hosting account already exists with this domain.'
                                        : 'Can be corrected until the account is created.' ?>
                                </div>
                            </div>
                            <div class="field">
                                <label for="billing_cycle">Billing cycle</label>
                                <select id="billing_cycle" name="billing_cycle">
                                    <?php foreach ($cycles as $key => $label): ?>
                                        <option value="<?= e($key) ?>" <?= (string) $service['billing_cycle'] === $key ? 'selected' : '' ?>>
                                            <?= e($label) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="amount">Recurring amount</label>
                                <input id="amount" name="amount" type="number" step="0.01" min="0"
                                       value="<?= e(number_format((float) $service['amount'], 2, '.', '')) ?>">
                                <div class="hint">Used for renewals when the product price is unavailable.</div>
                            </div>
                            <div class="field">
                                <label for="next_due_date">Next due date</label>
                                <input id="next_due_date" name="next_due_date" type="date"
                                       value="<?= e((string) ($service['next_due_date'] ?? '')) ?>">
                            </div>
                            <div class="field">
                                <label for="expiry_date">Term ends</label>
                                <input id="expiry_date" name="expiry_date" type="date"
                                       value="<?= e((string) ($service['expiry_date'] ?? '')) ?>">
                            </div>
                            <div class="field">
                                <label>Auto renewal</label>
                                <div class="check" style="padding-top:.5rem">
                                    <input id="auto_renew" name="auto_renew" type="checkbox" value="1"
                                        <?= (int) $service['auto_renew'] === 1 ? 'checked' : '' ?>>
                                    <label for="auto_renew">Generate renewal invoices</label>
                                </div>
                            </div>
                            <div class="field full">
                                <label for="admin_notes">Internal notes</label>
                                <textarea id="admin_notes" name="admin_notes" rows="3" maxlength="5000"><?= e((string) ($service['admin_notes'] ?? '')) ?></textarea>
                            </div>
                        </div>
                        <button class="btn" type="submit">Save service</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card__head"><h3>Service history</h3></div>
            <div class="card__body">
                <?php if ($logs === []): ?>
                    <p class="small muted mb-0">No history recorded yet.</p>
                <?php else: ?>
                    <ul class="timeline">
                        <?php foreach ($logs as $log): ?>
                            <li class="is-<?= e((string) $log['status']) ?>">
                                <span class="timeline__time">
                                    <?= e(format_date((string) $log['created_at'], true)) ?> UTC
                                    &middot; <?= e((string) ($log['actor'] ?? 'Automation')) ?>
                                    &middot; <?= e((string) $log['action']) ?>
                                </span>
                                <span class="timeline__text"><?= e((string) $log['message']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($jobs !== []): ?>
            <div class="card">
                <div class="card__head"><h3>Provisioning jobs</h3></div>
                <div class="card__body card__body--flush">
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead><tr><th>Job</th><th>Action</th><th>Status</th><th>Attempts</th><th>Last error</th><th class="actions"></th></tr></thead>
                            <tbody>
                            <?php foreach ($jobs as $job): ?>
                                <tr>
                                    <td data-label="Job">#<?= e((string) (int) $job['id']) ?></td>
                                    <td data-label="Action"><?= e(human_status((string) $job['action'])) ?></td>
                                    <td data-label="Status">
                                        <span class="badge badge--<?= e(status_badge((string) $job['status'])) ?>">
                                            <?= e(human_status((string) $job['status'])) ?>
                                        </span>
                                    </td>
                                    <td data-label="Attempts"><?= e((string) (int) $job['attempts']) ?>/<?= e((string) (int) $job['max_attempts']) ?></td>
                                    <td data-label="Last error" class="small"><?= e(substr((string) ($job['last_error'] ?? ''), 0, 90)) ?></td>
                                    <td class="actions" data-label="">
                                        <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/provisioning/' . (int) $job['id'])) ?>">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card__head"><h3>Invoices</h3></div>
            <div class="card__body card__body--flush">
                <?php if ($invoices === []): ?>
                    <div class="empty" style="padding:2rem"><p class="mb-0">No invoices reference this service.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead><tr><th>Invoice</th><th>Due</th><th class="right">Total</th><th>Status</th><th class="actions"></th></tr></thead>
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
                                        <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/invoices/' . (int) $invoice['id'])) ?>">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <?php if ($canManage): ?>
            <div class="card">
                <div class="card__head"><h3>Lifecycle</h3></div>
                <div class="card__body">
                    <p class="small muted">
                        Every action below is queued so the admin panel never blocks on the CyberPanel API, and transient
                        failures retry automatically.
                    </p>

                    <?php if (!$isTerminal): ?>
                        <?php if ((string) $service['status'] === 'suspended'): ?>
                            <form method="post" action="<?= e(url('/admin/services/' . $serviceId . '/unsuspend')) ?>" class="mb-1">
                                <?= csrf_field() ?>
                                <button class="btn btn--success btn--block btn--sm" type="submit">Unsuspend service</button>
                            </form>
                        <?php elseif ((string) $service['status'] === 'active'): ?>
                            <button class="btn btn--ghost btn--block btn--sm mb-1" type="button" data-modal-open="suspend-modal">
                                Suspend service
                            </button>
                        <?php endif; ?>

                        <?php if ((string) $service['provisioning_status'] !== 'completed'): ?>
                            <form method="post" action="<?= e(url('/admin/services/' . $serviceId . '/retry')) ?>" class="mb-1">
                                <?= csrf_field() ?>
                                <button class="btn btn--block btn--sm" type="submit">Retry provisioning</button>
                            </form>
                        <?php endif; ?>

                        <form method="post" action="<?= e(url('/admin/services/' . $serviceId . '/sync')) ?>" class="mb-1">
                            <?= csrf_field() ?>
                            <button class="btn btn--ghost btn--block btn--sm" type="submit">Sync from server</button>
                        </form>

                        <?php if ((string) $service['provisioning_status'] === 'completed'): ?>
                            <form method="post" action="<?= e(url('/admin/services/' . $serviceId . '/password-reset')) ?>" class="mb-1"
                                  data-confirm="Rotate the control panel password for this account?">
                                <?= csrf_field() ?>
                                <button class="btn btn--ghost btn--block btn--sm" type="submit">Reset panel password</button>
                            </form>
                        <?php endif; ?>

                        <button class="btn btn--danger btn--block btn--sm mt-2" type="button" data-modal-open="terminate-modal">
                            Terminate service
                        </button>
                    <?php else: ?>
                        <p class="small mb-0">
                            This service is <?= e(human_status((string) $service['status'])) ?>. Create a new order to host this
                            domain again.
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card">
                <div class="card__head"><h3>Move / change plan</h3></div>
                <div class="card__body">
                    <form method="post" action="<?= e(url('/admin/services/' . $serviceId . '/package')) ?>" class="mb-2">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label for="package">CyberPanel package</label>
                            <input id="package" name="package" type="text" maxlength="120"
                                   value="<?= e((string) ($service['cyberpanel_package'] ?? '')) ?>">
                            <div class="hint">Must exist on the server. Changes resource limits, not the billing amount.</div>
                        </div>
                        <button class="btn btn--ghost btn--block btn--sm" type="submit">Change package</button>
                    </form>

                    <form method="post" action="<?= e(url('/admin/services/' . $serviceId . '/server')) ?>">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label for="server_id">Server</label>
                            <select id="server_id" name="server_id">
                                <?php foreach ($servers as $server): ?>
                                    <option value="<?= e((string) (int) $server['id']) ?>"
                                        <?= (int) ($service['server_id'] ?? 0) === (int) $server['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $server['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="hint">Re-points billing only. Files are not migrated automatically.</div>
                        </div>
                        <button class="btn btn--ghost btn--block btn--sm" type="submit"
                                data-confirm="Reassign this service to the selected server? Data is not migrated.">
                            Change server
                        </button>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card__body">
                    <p class="small muted mb-0">You have read-only access to services.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canManage && !$isTerminal): ?>
    <div class="modal" id="suspend-modal">
        <div class="modal__mask"></div>
        <div class="modal__panel">
            <form method="post" action="<?= e(url('/admin/services/' . $serviceId . '/suspend')) ?>">
                <?= csrf_field() ?>
                <div class="modal__head"><h3>Suspend service</h3><button class="modal__close" type="button" data-modal-close>&times;</button></div>
                <div class="modal__body">
                    <p class="small">
                        The website stops serving traffic but all files, databases and email stay intact. The customer is
                        emailed with the reason.
                    </p>
                    <div class="field">
                        <label for="suspend-reason">Reason shown to the customer <span class="req">*</span></label>
                        <input id="suspend-reason" name="reason" type="text" maxlength="255" required
                               value="Suspended by staff">
                    </div>
                </div>
                <div class="modal__foot">
                    <button class="btn btn--ghost" type="button" data-modal-close>Cancel</button>
                    <button class="btn" type="submit">Queue suspension</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal" id="terminate-modal">
        <div class="modal__mask"></div>
        <div class="modal__panel">
            <form method="post" action="<?= e(url('/admin/services/' . $serviceId . '/terminate')) ?>">
                <?= csrf_field() ?>
                <div class="modal__head"><h3>Terminate service</h3><button class="modal__close" type="button" data-modal-close>&times;</button></div>
                <div class="modal__body">
                    <div class="alert alert--error">
                        <strong>This deletes the hosting account on the server.</strong>
                        Files, databases and email for <?= e((string) $service['domain']) ?> are removed permanently.
                        Take a backup first if the customer may return.
                    </div>
                    <div class="field">
                        <label for="confirm_domain">Type the domain to confirm <span class="req">*</span></label>
                        <input id="confirm_domain" name="confirm_domain" type="text" required autocomplete="off"
                               placeholder="<?= e((string) $service['domain']) ?>">
                    </div>
                    <div class="field">
                        <label for="terminate-reason">Reason <span class="req">*</span></label>
                        <input id="terminate-reason" name="reason" type="text" maxlength="255" required>
                    </div>
                </div>
                <div class="modal__foot">
                    <button class="btn btn--ghost" type="button" data-modal-close>Cancel</button>
                    <button class="btn btn--danger" type="submit">Terminate permanently</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
