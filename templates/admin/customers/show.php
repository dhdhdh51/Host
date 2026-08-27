<?php
/**
 * @var array<string,mixed>       $customer
 * @var App\Core\Paginator        $services
 * @var list<array<string,mixed>> $invoices
 * @var list<array<string,mixed>> $orders
 * @var list<array<string,mixed>> $payments
 * @var list<array<string,mixed>> $tickets
 * @var list<array<string,mixed>> $activity
 * @var bool                      $canEdit
 */
$customerId = (int) $customer['id'];
$fullName   = trim(((string) $customer['first_name']) . ' ' . ((string) $customer['last_name']));
?>
<p class="small"><a href="<?= e(url('/admin/customers')) ?>">&larr; All customers</a></p>

<div class="card">
    <div class="card__head">
        <div>
            <h2 style="margin-bottom:.1rem"><?= e($fullName) ?></h2>
            <div class="small muted">
                <?= e((string) $customer['email']) ?>
                <?php if (($customer['company'] ?? '') !== ''): ?> &middot; <?= e((string) $customer['company']) ?><?php endif; ?>
            </div>
        </div>
        <div class="grow"></div>
        <span class="badge badge--<?= e(status_badge((string) $customer['status'])) ?>">
            <?= e(human_status((string) $customer['status'])) ?>
        </span>
        <?php if ($canEdit): ?>
            <button class="btn btn--ghost btn--sm" type="button" data-modal-open="status-modal">Change status</button>
            <button class="btn btn--ghost btn--sm" type="button" data-modal-open="password-modal">Set password</button>
        <?php endif; ?>
    </div>
</div>

<div class="tabs">
    <a class="is-active" href="#profile">Profile</a>
    <a href="#services">Services (<?= e((string) $services->total) ?>)</a>
    <a href="#invoices">Invoices</a>
    <a href="#payments">Payments</a>
    <a href="#orders">Orders</a>
    <a href="#tickets">Tickets</a>
</div>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div>
        <div class="card" id="profile">
            <div class="card__head"><h3>Profile &amp; billing address</h3></div>
            <div class="card__body">
                <?php if ($canEdit): ?>
                    <form method="post" action="<?= e(url('/admin/customers/' . $customerId)) ?>">
                        <?= csrf_field() ?>
                        <div class="form-grid">
                            <div class="field">
                                <label for="first_name">First name <span class="req">*</span></label>
                                <input id="first_name" name="first_name" type="text" maxlength="60" required
                                       value="<?= e((string) $customer['first_name']) ?>">
                            </div>
                            <div class="field">
                                <label for="last_name">Last name <span class="req">*</span></label>
                                <input id="last_name" name="last_name" type="text" maxlength="60" required
                                       value="<?= e((string) $customer['last_name']) ?>">
                            </div>
                            <div class="field">
                                <label for="email">Email <span class="req">*</span></label>
                                <input id="email" name="email" type="email" maxlength="190" required
                                       value="<?= e((string) $customer['email']) ?>">
                            </div>
                            <div class="field">
                                <label for="phone">Phone</label>
                                <input id="phone" name="phone" type="tel" maxlength="30"
                                       value="<?= e((string) ($customer['phone'] ?? '')) ?>">
                            </div>
                            <div class="field full">
                                <label for="company">Company</label>
                                <input id="company" name="company" type="text" maxlength="150"
                                       value="<?= e((string) ($customer['company'] ?? '')) ?>">
                            </div>
                            <div class="field full">
                                <label for="address1">Address line 1</label>
                                <input id="address1" name="address1" type="text" maxlength="190"
                                       value="<?= e((string) ($customer['address1'] ?? '')) ?>">
                            </div>
                            <div class="field full">
                                <label for="address2">Address line 2</label>
                                <input id="address2" name="address2" type="text" maxlength="190"
                                       value="<?= e((string) ($customer['address2'] ?? '')) ?>">
                            </div>
                            <div class="field">
                                <label for="city">City</label>
                                <input id="city" name="city" type="text" maxlength="90"
                                       value="<?= e((string) ($customer['city'] ?? '')) ?>">
                            </div>
                            <div class="field">
                                <label for="state">State / region</label>
                                <input id="state" name="state" type="text" maxlength="90"
                                       value="<?= e((string) ($customer['state'] ?? '')) ?>">
                            </div>
                            <div class="field">
                                <label for="postcode">ZIP / postal code</label>
                                <input id="postcode" name="postcode" type="text" maxlength="20"
                                       value="<?= e((string) ($customer['postcode'] ?? '')) ?>">
                            </div>
                            <div class="field">
                                <label for="country">Country code</label>
                                <input id="country" name="country" type="text" maxlength="2"
                                       value="<?= e((string) ($customer['country'] ?? '')) ?>">
                            </div>
                            <div class="field full">
                                <label for="tax_id">Tax / GST number</label>
                                <input id="tax_id" name="tax_id" type="text" maxlength="60"
                                       value="<?= e((string) ($customer['tax_id'] ?? '')) ?>">
                            </div>
                            <div class="field full">
                                <label for="admin_notes">Internal notes</label>
                                <textarea id="admin_notes" name="admin_notes" rows="4" maxlength="5000"
                                          placeholder="Only staff can see this."><?= e((string) ($customer['admin_notes'] ?? '')) ?></textarea>
                            </div>
                        </div>
                        <button class="btn" type="submit">Save customer</button>
                    </form>
                <?php else: ?>
                    <table class="kv">
                        <tbody>
                        <tr><th>Name</th><td><?= e($fullName) ?></td></tr>
                        <tr><th>Email</th><td><?= e((string) $customer['email']) ?></td></tr>
                        <tr><th>Phone</th><td><?= e((string) ($customer['phone'] ?? '—')) ?></td></tr>
                        <tr><th>Company</th><td><?= e((string) ($customer['company'] ?? '—')) ?></td></tr>
                        <tr><th>Country</th><td><?= e((string) ($customer['country'] ?? '—')) ?></td></tr>
                        </tbody>
                    </table>
                    <p class="hint">You have read-only access to customer records.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="card" id="services">
            <div class="card__head"><h3>Services</h3></div>
            <div class="card__body card__body--flush">
                <?php if ($services->isEmpty()): ?>
                    <div class="empty" style="padding:2rem"><p class="mb-0">This customer has no services.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead><tr><th>Domain</th><th>Plan</th><th>Status</th><th>Next due</th><th class="actions"></th></tr></thead>
                            <tbody>
                            <?php foreach ($services->items as $service): ?>
                                <tr>
                                    <td data-label="Domain"><strong><?= e((string) $service['domain']) ?></strong></td>
                                    <td data-label="Plan"><?= e((string) ($service['product_name'] ?? '')) ?></td>
                                    <td data-label="Status">
                                        <span class="badge badge--<?= e(status_badge((string) $service['status'])) ?>">
                                            <?= e(human_status((string) $service['status'])) ?>
                                        </span>
                                    </td>
                                    <td data-label="Next due"><?= e(format_date((string) ($service['next_due_date'] ?? ''))) ?></td>
                                    <td class="actions" data-label="">
                                        <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/services/' . (int) $service['id'])) ?>">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card" id="invoices">
            <div class="card__head"><h3>Invoices</h3></div>
            <div class="card__body card__body--flush">
                <?php if ($invoices === []): ?>
                    <div class="empty" style="padding:2rem"><p class="mb-0">No invoices.</p></div>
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

        <div class="card" id="payments">
            <div class="card__head"><h3>Payments</h3></div>
            <div class="card__body card__body--flush">
                <?php if ($payments === []): ?>
                    <div class="empty" style="padding:2rem"><p class="mb-0">No payments recorded.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead><tr><th>Date</th><th>Gateway</th><th>Invoice</th><th class="right">Amount</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td data-label="Date" class="small"><?= e(format_date((string) ($payment['paid_at'] ?? ''), true)) ?></td>
                                    <td data-label="Gateway"><?= e(ucfirst((string) $payment['gateway'])) ?></td>
                                    <td data-label="Invoice">
                                        <a href="<?= e(url('/admin/invoices/' . (int) $payment['invoice_id'])) ?>">
                                            <?= e((string) $payment['invoice_number']) ?>
                                        </a>
                                    </td>
                                    <td data-label="Amount" class="right"><?= e(money((float) $payment['amount'], (string) $payment['currency'])) ?></td>
                                    <td data-label="Status">
                                        <span class="badge badge--<?= e(status_badge((string) $payment['status'])) ?>">
                                            <?= e(human_status((string) $payment['status'])) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card" id="orders">
            <div class="card__head"><h3>Orders</h3></div>
            <div class="card__body card__body--flush">
                <?php if ($orders === []): ?>
                    <div class="empty" style="padding:2rem"><p class="mb-0">No orders.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead><tr><th>Order</th><th>Placed</th><th class="right">Total</th><th>Status</th><th class="actions"></th></tr></thead>
                            <tbody>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td data-label="Order"><?= e((string) $order['order_number']) ?></td>
                                    <td data-label="Placed" class="small"><?= e(format_date((string) $order['created_at'])) ?></td>
                                    <td data-label="Total" class="right"><?= e(money((float) $order['total'], (string) $order['currency'])) ?></td>
                                    <td data-label="Status">
                                        <span class="badge badge--<?= e(status_badge((string) $order['status'])) ?>">
                                            <?= e(human_status((string) $order['status'])) ?>
                                        </span>
                                    </td>
                                    <td class="actions" data-label="">
                                        <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/orders/' . (int) $order['id'])) ?>">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card" id="tickets">
            <div class="card__head"><h3>Tickets</h3></div>
            <div class="card__body card__body--flush">
                <?php if ($tickets === []): ?>
                    <div class="empty" style="padding:2rem"><p class="mb-0">No tickets.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead><tr><th>Ticket</th><th>Subject</th><th>Status</th><th>Updated</th><th class="actions"></th></tr></thead>
                            <tbody>
                            <?php foreach ($tickets as $ticket): ?>
                                <tr>
                                    <td data-label="Ticket"><code><?= e((string) $ticket['ticket_number']) ?></code></td>
                                    <td data-label="Subject"><?= e((string) $ticket['subject']) ?></td>
                                    <td data-label="Status">
                                        <span class="badge badge--<?= e(status_badge((string) $ticket['status'])) ?>">
                                            <?= e(human_status((string) $ticket['status'])) ?>
                                        </span>
                                    </td>
                                    <td data-label="Updated" class="small"><?= e(format_date((string) $ticket['updated_at'], true)) ?></td>
                                    <td class="actions" data-label="">
                                        <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/tickets/' . (int) $ticket['id'])) ?>">Open</a>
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
        <div class="card">
            <div class="card__head"><h3>Account</h3></div>
            <div class="card__body">
                <table class="kv">
                    <tbody>
                    <tr><th>Customer ID</th><td>#<?= e((string) $customerId) ?></td></tr>
                    <tr>
                        <th>Email verified</th>
                        <td><?= ($customer['email_verified_at'] ?? null) !== null
                                ? '<span class="badge badge--success">Yes</span>'
                                : '<span class="badge badge--warning">No</span>' ?></td>
                    </tr>
                    <tr><th>Registered</th><td><?= e(format_date((string) $customer['created_at'], true)) ?></td></tr>
                    <tr><th>Last sign-in</th><td><?= e(format_date((string) ($customer['last_login_at'] ?? ''), true)) ?></td></tr>
                    <tr><th>Last IP</th><td class="small"><?= e((string) ($customer['last_login_ip'] ?? '—')) ?></td></tr>
                    <tr><th>Failed sign-ins</th><td><?= e((string) (int) ($customer['failed_logins'] ?? 0)) ?></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($activity !== []): ?>
            <div class="card">
                <div class="card__head"><h3>Recent platform activity</h3></div>
                <div class="card__body">
                    <ul class="timeline">
                        <?php foreach (array_slice($activity, 0, 10) as $entry): ?>
                            <li>
                                <span class="timeline__time"><?= e(format_date((string) $entry['created_at'], true)) ?></span>
                                <span class="timeline__text"><?= e((string) $entry['description']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canEdit): ?>
    <div class="modal" id="status-modal">
        <div class="modal__mask"></div>
        <div class="modal__panel">
            <form method="post" action="<?= e(url('/admin/customers/' . $customerId . '/status')) ?>">
                <?= csrf_field() ?>
                <div class="modal__head">
                    <h3>Change account status</h3>
                    <button class="modal__close" type="button" data-modal-close>&times;</button>
                </div>
                <div class="modal__body">
                    <div class="field">
                        <label for="status">Status</label>
                        <select id="status" name="status" required>
                            <?php foreach (['active', 'pending', 'inactive', 'suspended', 'closed'] as $option): ?>
                                <option value="<?= e($option) ?>" <?= (string) $customer['status'] === $option ? 'selected' : '' ?>>
                                    <?= e(human_status($option)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="alert alert--info mb-0">
                        Suspending the account blocks sign-in. It does <strong>not</strong> suspend hosting - do that from
                        each service so billing and hosting never drift apart.
                    </div>
                </div>
                <div class="modal__foot">
                    <button class="btn btn--ghost" type="button" data-modal-close>Cancel</button>
                    <button class="btn" type="submit">Save status</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal" id="password-modal">
        <div class="modal__mask"></div>
        <div class="modal__panel">
            <form method="post" action="<?= e(url('/admin/customers/' . $customerId . '/password')) ?>">
                <?= csrf_field() ?>
                <div class="modal__head">
                    <h3>Set a new password</h3>
                    <button class="modal__close" type="button" data-modal-close>&times;</button>
                </div>
                <div class="modal__body">
                    <div class="field">
                        <label for="new_password">New password <span class="req">*</span></label>
                        <input id="new_password" name="password" type="password" autocomplete="new-password" required>
                        <div class="hint">Minimum 10 characters with upper case, lower case, a number and a symbol.</div>
                    </div>
                    <p class="small muted mb-0">
                        This action is recorded in the audit log. Prefer sending the customer a reset link when possible.
                    </p>
                </div>
                <div class="modal__foot">
                    <button class="btn btn--ghost" type="button" data-modal-close>Cancel</button>
                    <button class="btn" type="submit">Set password</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<style>
    @media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }
</style>
