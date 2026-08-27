<?php
/**
 * @var array<string,mixed>       $order
 * @var list<array<string,mixed>> $items
 * @var array<string,mixed>|null  $invoice
 */
?>
<p class="small"><a href="<?= e(url('/client/orders')) ?>">&larr; All orders</a></p>

<div class="card">
    <div class="card__head">
        <h2>Order <?= e((string) $order['order_number']) ?></h2>
        <span class="badge badge--<?= e(status_badge((string) $order['status'])) ?>">
            <?= e(human_status((string) $order['status'])) ?>
        </span>
        <div class="grow"></div>
        <?php if ($invoice !== null): ?>
            <a class="btn btn--sm" href="<?= e(url('/client/invoices/' . (int) $invoice['id'])) ?>">
                <?= round((float) $invoice['balance'], 2) > 0 ? 'Pay invoice' : 'View invoice' ?>
            </a>
        <?php endif; ?>
    </div>
    <div class="card__body card__body--flush">
        <div class="table-wrap">
            <table class="data stack">
                <thead>
                <tr><th>Item</th><th>Domain</th><th>Cycle</th><th class="right">Amount</th><th>Setup status</th></tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td data-label="Item"><strong><?= e((string) $item['description']) ?></strong></td>
                        <td data-label="Domain"><?= e((string) ($item['domain'] ?? '—')) ?></td>
                        <td data-label="Cycle"><?= e(cycle_label((string) $item['billing_cycle'])) ?></td>
                        <td data-label="Amount" class="right"><?= e(money((float) $item['total'], (string) $order['currency'])) ?></td>
                        <td data-label="Setup status">
                            <?php if (($item['svc_id'] ?? null) !== null): ?>
                                <a href="<?= e(url('/client/services/' . (int) $item['svc_id'])) ?>">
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
        <div class="summary" style="max-width:340px;margin-left:auto">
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
            <div class="summary__row summary__row--total">
                <span>Total</span><span><?= e(money((float) $order['total'], (string) $order['currency'])) ?></span>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card__head"><h3>Order details</h3></div>
    <div class="card__body">
        <table class="kv">
            <tbody>
            <tr><th>Placed</th><td><?= e(format_date((string) $order['created_at'], true)) ?> UTC</td></tr>
            <tr><th>Payment method</th><td><?= e(($order['payment_method'] ?? '') !== '' ? ucfirst((string) $order['payment_method']) : 'Not selected') ?></td></tr>
            <tr><th>Paid at</th><td><?= e(format_date((string) ($order['paid_at'] ?? ''), true)) ?></td></tr>
            <tr><th>Setup status</th><td><?= e(human_status((string) $order['provisioning_status'])) ?></td></tr>
            <?php if (($order['notes'] ?? '') !== ''): ?>
                <tr><th>Your notes</th><td><?= nl2br(e((string) $order['notes'])) ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
