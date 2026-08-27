<?php
/**
 * @var array<string,mixed>       $payment
 * @var list<array<string,mixed>> $refunds
 * @var float                     $refundable
 * @var bool                      $apiRefunds
 * @var string                    $gatewayLabel
 * @var bool                      $canRefund
 */
$paymentId = (int) $payment['id'];
$currency  = (string) $payment['currency'];
?>
<p class="small"><a href="<?= e(url('/admin/payments')) ?>">&larr; All payments</a></p>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div class="card">
        <div class="card__head">
            <h2>Payment #<?= e((string) $paymentId) ?></h2>
            <span class="badge badge--<?= e(status_badge((string) $payment['status'])) ?>">
                <?= e(human_status((string) $payment['status'])) ?>
            </span>
        </div>
        <div class="card__body">
            <table class="kv">
                <tbody>
                <tr><th>Amount</th><td><strong><?= e(money((float) $payment['amount'], $currency)) ?></strong></td></tr>
                <tr><th>Refunded</th><td><?= e(money((float) $payment['refunded_amount'], $currency)) ?></td></tr>
                <tr><th>Net</th><td><?= e(money((float) $payment['amount'] - (float) $payment['refunded_amount'], $currency)) ?></td></tr>
                <tr><th>Gateway</th><td><?= e($gatewayLabel) ?></td></tr>
                <tr><th>Reference</th><td class="break"><code><?= e((string) $payment['transaction_id']) ?></code></td></tr>
                <tr><th>Paid at</th><td><?= e(format_date((string) ($payment['paid_at'] ?? ''), true)) ?> UTC</td></tr>
                <tr>
                    <th>Invoice</th>
                    <td><a href="<?= e(url('/admin/invoices/' . (int) $payment['invoice_id'])) ?>"><?= e((string) $payment['invoice_number']) ?></a></td>
                </tr>
                <tr>
                    <th>Customer</th>
                    <td>
                        <a href="<?= e(url('/admin/customers/' . (int) $payment['user_id'])) ?>"><?= e((string) $payment['customer']) ?></a>
                        <div class="tiny muted"><?= e((string) $payment['email']) ?></div>
                    </td>
                </tr>
                <?php if (($payment['notes'] ?? '') !== ''): ?>
                    <tr><th>Notes</th><td class="small"><?= nl2br(e((string) $payment['notes'])) ?></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div>
        <?php if ($canRefund && $refundable > 0): ?>
            <div class="card">
                <div class="card__head"><h3>Issue a refund</h3></div>
                <div class="card__body">
                    <form method="post" action="<?= e(url('/admin/payments/' . $paymentId . '/refund')) ?>">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label for="amount">Refund amount <span class="req">*</span></label>
                            <input id="amount" name="amount" type="number" step="0.01" min="0.01"
                                   max="<?= e(number_format($refundable, 2, '.', '')) ?>" required
                                   value="<?= e(number_format($refundable, 2, '.', '')) ?>">
                            <div class="hint">Maximum refundable: <?= e(money($refundable, $currency)) ?></div>
                        </div>
                        <div class="field">
                            <label for="reason">Reason <span class="req">*</span></label>
                            <input id="reason" name="reason" type="text" maxlength="255" required>
                        </div>
                        <div class="field">
                            <label for="service_action">What happens to the hosting?</label>
                            <select id="service_action" name="service_action" required>
                                <option value="none">Leave the service running</option>
                                <option value="suspend">Suspend the service</option>
                                <option value="terminate">Terminate the service (deletes data)</option>
                            </select>
                            <div class="hint">Nothing is deleted unless you explicitly choose termination.</div>
                        </div>

                        <?php if ($apiRefunds): ?>
                            <div class="check mb-2">
                                <input id="via_gateway" name="via_gateway" type="checkbox" value="1" checked>
                                <label for="via_gateway">
                                    Send the refund through <?= e($gatewayLabel) ?>'s API
                                    <div class="hint">Uncheck if you already refunded in the gateway dashboard.</div>
                                </label>
                            </div>
                        <?php else: ?>
                            <div class="alert alert--info">
                                This gateway has no refund API here. Refund the customer in its dashboard first, then record
                                it below so the ledger matches.
                            </div>
                        <?php endif; ?>

                        <button class="btn btn--danger btn--block" type="submit"
                                data-confirm="Issue this refund? The invoice and service policy are applied immediately.">
                            Issue refund
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card__head"><h3>Refund history</h3></div>
            <div class="card__body">
                <?php if ($refunds === []): ?>
                    <p class="small muted mb-0">No refunds on this payment.</p>
                <?php else: ?>
                    <table class="kv">
                        <tbody>
                        <?php foreach ($refunds as $refund): ?>
                            <tr>
                                <th>
                                    <?= e(format_date((string) $refund['created_at'], true)) ?>
                                    <div class="tiny muted"><?= e((string) ($refund['reason'] ?? '')) ?></div>
                                    <?php if (($refund['gateway_refund_id'] ?? '') !== ''): ?>
                                        <div class="tiny muted break"><code><?= e((string) $refund['gateway_refund_id']) ?></code></div>
                                    <?php endif; ?>
                                </th>
                                <td class="right">
                                    <strong><?= e(money((float) $refund['amount'], (string) $refund['currency'])) ?></strong>
                                    <div class="tiny">
                                        <span class="badge badge--<?= e(status_badge((string) $refund['status'])) ?>">
                                            <?= e(human_status((string) $refund['status'])) ?>
                                        </span>
                                    </div>
                                    <?php if ((string) $refund['service_action'] !== 'none'): ?>
                                        <div class="tiny muted">Service: <?= e((string) $refund['service_action']) ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
