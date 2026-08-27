<?php
/**
 * @var array<string,mixed>       $order
 * @var list<array<string,mixed>> $items
 * @var array<string,mixed>|null  $invoice
 * @var array<string,string>      $statuses
 */
use App\Core\Auth;
$orderId  = (int) $order['id'];
$canManage = Auth::can('orders.manage');
?>
<p class="small"><a href="<?= e(url('/admin/orders')) ?>">&larr; All orders</a></p>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div>
        <div class="card">
            <div class="card__head">
                <h2>Order <?= e((string) $order['order_number']) ?></h2>
                <span class="badge badge--<?= e(status_badge((string) $order['status'])) ?>">
                    <?= e(human_status((string) $order['status'])) ?>
                </span>
                <span class="badge badge--<?= e(status_badge((string) $order['provisioning_status'])) ?>">
                    Setup: <?= e(human_status((string) $order['provisioning_status'])) ?>
                </span>
            </div>
            <div class="card__body card__body--flush">
                <div class="table-wrap">
                    <table class="data stack">
                        <thead><tr><th>Item</th><th>Domain</th><th>Cycle</th><th class="right">Total</th><th>Service</th></tr></thead>
                        <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td data-label="Item"><strong><?= e((string) $item['description']) ?></strong></td>
                                <td data-label="Domain"><?= e((string) ($item['domain'] ?? '—')) ?></td>
                                <td data-label="Cycle"><?= e(cycle_label((string) $item['billing_cycle'])) ?></td>
                                <td data-label="Total" class="right"><?= e(money((float) $item['total'], (string) $order['currency'])) ?></td>
                                <td data-label="Service">
                                    <?php if (($item['svc_id'] ?? null) !== null): ?>
                                        <a href="<?= e(url('/admin/services/' . (int) $item['svc_id'])) ?>">
                                            <span class="badge badge--<?= e(status_badge((string) ($item['service_status'] ?? ''))) ?>">
                                                <?= e(human_status((string) ($item['service_status'] ?? ''))) ?>
                                            </span>
                                        </a>
                                    <?php else: ?>
                                        <span class="muted">&mdash;</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card__foot">
                <div class="summary" style="max-width:320px;margin-left:auto">
                    <div class="summary__row"><span>Subtotal</span><span><?= e(money((float) $order['subtotal'], (string) $order['currency'])) ?></span></div>
                    <?php if ((float) $order['setup_fees'] > 0): ?>
                        <div class="summary__row"><span>Setup fees</span><span><?= e(money((float) $order['setup_fees'], (string) $order['currency'])) ?></span></div>
                    <?php endif; ?>
                    <?php if ((float) $order['discount'] > 0): ?>
                        <div class="summary__row summary__row--discount">
                            <span>Discount<?= ($order['coupon_code'] ?? '') !== '' ? ' (' . e((string) $order['coupon_code']) . ')' : '' ?></span>
                            <span>&minus;<?= e(money((float) $order['discount'], (string) $order['currency'])) ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ((float) $order['tax'] > 0): ?>
                        <div class="summary__row"><span>Tax</span><span><?= e(money((float) $order['tax'], (string) $order['currency'])) ?></span></div>
                    <?php endif; ?>
                    <div class="summary__row summary__row--total"><span>Total</span><span><?= e(money((float) $order['total'], (string) $order['currency'])) ?></span></div>
                </div>
            </div>
        </div>

        <?php if ($canManage): ?>
            <div class="card">
                <div class="card__head"><h3>Internal notes</h3></div>
                <div class="card__body">
                    <form method="post" action="<?= e(url('/admin/orders/' . $orderId . '/notes')) ?>">
                        <?= csrf_field() ?>
                        <div class="field">
                            <textarea name="admin_notes" rows="4" maxlength="5000"><?= e((string) ($order['admin_notes'] ?? '')) ?></textarea>
                        </div>
                        <button class="btn btn--sm" type="submit">Save notes</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <div class="card">
            <div class="card__head"><h3>Customer</h3></div>
            <div class="card__body">
                <table class="kv">
                    <tbody>
                    <tr>
                        <th>Name</th>
                        <td>
                            <a href="<?= e(url('/admin/customers/' . (int) $order['user_id'])) ?>">
                                <?= e(trim(((string) $order['first_name']) . ' ' . ((string) $order['last_name']))) ?>
                            </a>
                        </td>
                    </tr>
                    <tr><th>Email</th><td class="small"><?= e((string) $order['email']) ?></td></tr>
                    <?php if (($order['phone'] ?? '') !== ''): ?>
                        <tr><th>Phone</th><td><?= e((string) $order['phone']) ?></td></tr>
                    <?php endif; ?>
                    <tr><th>Placed</th><td><?= e(format_date((string) $order['created_at'], true)) ?></td></tr>
                    <tr><th>Paid at</th><td><?= e(format_date((string) ($order['paid_at'] ?? ''), true)) ?></td></tr>
                    <tr><th>Method</th><td><?= e(($order['payment_method'] ?? '') !== '' ? ucfirst((string) $order['payment_method']) : '—') ?></td></tr>
                    <tr><th>IP address</th><td class="small"><?= e((string) ($order['ip_address'] ?? '—')) ?></td></tr>
                    </tbody>
                </table>
                <?php if (($order['notes'] ?? '') !== ''): ?>
                    <div class="alert alert--info mt-2 mb-0">
                        <strong>Customer note:</strong> <?= nl2br(e((string) $order['notes'])) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($invoice !== null): ?>
            <div class="card">
                <div class="card__head"><h3>Invoice</h3></div>
                <div class="card__body">
                    <table class="kv">
                        <tbody>
                        <tr><th>Number</th><td><a href="<?= e(url('/admin/invoices/' . (int) $invoice['id'])) ?>"><?= e((string) $invoice['invoice_number']) ?></a></td></tr>
                        <tr><th>Status</th><td><span class="badge badge--<?= e(status_badge((string) $invoice['status'])) ?>"><?= e(human_status((string) $invoice['status'])) ?></span></td></tr>
                        <tr><th>Balance</th><td><?= e(money((float) $invoice['balance'], (string) $invoice['currency'])) ?></td></tr>
                        </tbody>
                    </table>
                    <a class="btn btn--ghost btn--sm btn--block mt-2" href="<?= e(url('/admin/invoices/' . (int) $invoice['id'])) ?>">Open invoice</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canManage): ?>
            <div class="card">
                <div class="card__head"><h3>Actions</h3></div>
                <div class="card__body">
                    <form method="post" action="<?= e(url('/admin/orders/' . $orderId . '/provision')) ?>" class="mb-2">
                        <?= csrf_field() ?>
                        <button class="btn btn--block btn--sm" type="submit">Start / retry provisioning</button>
                        <div class="hint">Only works once the invoice is paid.</div>
                    </form>

                    <form method="post" action="<?= e(url('/admin/orders/' . $orderId . '/status')) ?>" class="mb-2">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label for="status">Set status</label>
                            <select id="status" name="status">
                                <?php foreach ($statuses as $value => $label): ?>
                                    <option value="<?= e($value) ?>" <?= (string) $order['status'] === $value ? 'selected' : '' ?>>
                                        <?= e($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="hint">Payments must be recorded on the invoice, not set here.</div>
                        </div>
                        <button class="btn btn--ghost btn--block btn--sm" type="submit">Update status</button>
                    </form>

                    <button class="btn btn--danger btn--block btn--sm" type="button" data-modal-open="cancel-order">Cancel order</button>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canManage): ?>
    <div class="modal" id="cancel-order">
        <div class="modal__mask"></div>
        <div class="modal__panel">
            <form method="post" action="<?= e(url('/admin/orders/' . $orderId . '/cancel')) ?>">
                <?= csrf_field() ?>
                <div class="modal__head"><h3>Cancel this order</h3><button class="modal__close" type="button" data-modal-close>&times;</button></div>
                <div class="modal__body">
                    <p class="small">
                        Pending services on this order are cancelled and its unpaid invoice is voided. Paid orders cannot be
                        cancelled here - refund the payment and terminate the service instead.
                    </p>
                    <div class="field">
                        <label for="cancel-reason">Reason <span class="req">*</span></label>
                        <input id="cancel-reason" name="reason" type="text" maxlength="255" required>
                    </div>
                </div>
                <div class="modal__foot">
                    <button class="btn btn--ghost" type="button" data-modal-close>Keep order</button>
                    <button class="btn btn--danger" type="submit">Cancel order</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
