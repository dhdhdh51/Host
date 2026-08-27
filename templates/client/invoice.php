<?php
/**
 * @var array<string,mixed>                          $invoice
 * @var list<array<string,mixed>>                    $items
 * @var list<array<string,mixed>>                    $payments
 * @var array<string,Modules\Payments\GatewayInterface> $gateways
 * @var string                                       $defaultGateway
 * @var string                                       $manualNotes
 * @var bool                                         $payable
 */
$invoiceId = (int) $invoice['id'];
$currency  = (string) $invoice['currency'];
?>
<p class="small"><a href="<?= e(url('/client/invoices')) ?>">&larr; All invoices</a></p>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.55fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div class="card">
        <div class="card__head">
            <h2>Invoice <?= e((string) $invoice['invoice_number']) ?></h2>
            <span class="badge badge--<?= e(status_badge((string) $invoice['status'])) ?>">
                <?= e(human_status((string) $invoice['status'])) ?>
            </span>
            <div class="grow"></div>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/client/invoices/' . $invoiceId . '/pdf')) ?>">Download PDF</a>
        </div>

        <div class="card__body">
            <div class="form-grid mb-2">
                <div>
                    <div class="tiny muted strong" style="text-transform:uppercase;letter-spacing:.05em">Billed to</div>
                    <div class="small">
                        <?= e(trim(((string) $invoice['first_name']) . ' ' . ((string) $invoice['last_name']))) ?><br>
                        <?php if (($invoice['company'] ?? '') !== ''): ?><?= e((string) $invoice['company']) ?><br><?php endif; ?>
                        <?php if (($invoice['address1'] ?? '') !== ''): ?><?= e((string) $invoice['address1']) ?><br><?php endif; ?>
                        <?php
                        $locality = array_filter([
                            (string) ($invoice['city'] ?? ''),
                            (string) ($invoice['state'] ?? ''),
                            (string) ($invoice['postcode'] ?? ''),
                        ]);
                        ?>
                        <?php if ($locality !== []): ?><?= e(implode(', ', $locality)) ?><br><?php endif; ?>
                        <?= e((string) $invoice['email']) ?>
                    </div>
                </div>
                <div>
                    <table class="kv">
                        <tbody>
                        <tr><th>Issued</th><td><?= e(format_date((string) $invoice['issue_date'])) ?></td></tr>
                        <tr><th>Due</th><td><?= e(format_date((string) $invoice['due_date'])) ?></td></tr>
                        <?php if (($invoice['order_number'] ?? '') !== ''): ?>
                            <tr><th>Order</th><td><?= e((string) $invoice['order_number']) ?></td></tr>
                        <?php endif; ?>
                        <?php if (($invoice['paid_at'] ?? '') !== ''): ?>
                            <tr><th>Paid</th><td><?= e(format_date((string) $invoice['paid_at'], true)) ?></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Description</th><th class="right">Qty</th><th class="right">Amount</th><th class="right">Total</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td data-label="Description">
                                <?= e((string) $item['description']) ?>
                                <?php if (($item['period_start'] ?? '') !== '' && ($item['period_end'] ?? '') !== ''): ?>
                                    <div class="tiny muted">
                                        Period <?= e(format_date((string) $item['period_start'])) ?>
                                        &ndash; <?= e(format_date((string) $item['period_end'])) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Qty" class="right"><?= e((string) (int) $item['quantity']) ?></td>
                            <td data-label="Amount" class="right"><?= e(money((float) $item['unit_amount'], $currency)) ?></td>
                            <td data-label="Total" class="right"><?= e(money((float) $item['total'], $currency)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="summary mt-2" style="max-width:340px;margin-left:auto">
                <div class="summary__row"><span>Subtotal</span><span><?= e(money((float) $invoice['subtotal'], $currency)) ?></span></div>
                <?php if ((float) $invoice['discount'] > 0): ?>
                    <div class="summary__row summary__row--discount">
                        <span>Discount</span><span>&minus;<?= e(money((float) $invoice['discount'], $currency)) ?></span>
                    </div>
                <?php endif; ?>
                <?php if ((float) $invoice['tax'] > 0): ?>
                    <div class="summary__row"><span>Tax</span><span><?= e(money((float) $invoice['tax'], $currency)) ?></span></div>
                <?php endif; ?>
                <div class="summary__row summary__row--total">
                    <span>Total</span><span><?= e(money((float) $invoice['total'], $currency)) ?></span>
                </div>
                <?php if ((float) $invoice['paid_amount'] > 0): ?>
                    <div class="summary__row"><span>Paid</span><span><?= e(money((float) $invoice['paid_amount'], $currency)) ?></span></div>
                <?php endif; ?>
                <div class="summary__row strong">
                    <span>Balance due</span><span><?= e(money((float) $invoice['balance'], $currency)) ?></span>
                </div>
            </div>

            <?php if (($invoice['notes'] ?? '') !== ''): ?>
                <p class="small muted mt-2 mb-0"><?= nl2br(e((string) $invoice['notes'])) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <?php if ($payable): ?>
            <div class="card">
                <div class="card__head"><h3>Pay this invoice</h3></div>
                <div class="card__body">
                    <?php if ($gateways === []): ?>
                        <div class="alert alert--warning mb-0">
                            No online payment method is enabled right now. Please contact support to settle this invoice.
                        </div>
                    <?php else: ?>
                        <form method="post" action="<?= e(url('/client/invoices/' . $invoiceId . '/pay')) ?>">
                            <?= csrf_field() ?>
                            <?php foreach ($gateways as $key => $gateway): ?>
                                <div class="check mb-1">
                                    <input id="gw-<?= e($key) ?>" type="radio" name="gateway" value="<?= e($key) ?>"
                                        <?= $defaultGateway === $key ? 'checked' : '' ?> required>
                                    <label for="gw-<?= e($key) ?>"><?= e($gateway->label()) ?></label>
                                </div>
                            <?php endforeach; ?>

                            <button class="btn btn--block mt-2" type="submit">
                                Pay <?= e(money((float) $invoice['balance'], $currency)) ?>
                            </button>
                            <p class="hint center">
                                You are taken to the provider's secure page. We never see or store your card details.
                            </p>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (isset($gateways['manual'])): ?>
                <div class="card">
                    <div class="card__head"><h3>Already sent a bank transfer?</h3></div>
                    <div class="card__body">
                        <?php if ($manualNotes !== ''): ?>
                            <p class="small muted"><?= nl2br(e($manualNotes)) ?></p>
                        <?php endif; ?>
                        <form method="post" action="<?= e(url('/client/invoices/' . $invoiceId . '/report-transfer')) ?>">
                            <?= csrf_field() ?>
                            <div class="field">
                                <label for="reference">Transfer reference <span class="req">*</span></label>
                                <input id="reference" name="reference" type="text" maxlength="100" required
                                       placeholder="UTR / transaction reference">
                            </div>
                            <div class="field">
                                <label for="note">Anything we should know?</label>
                                <textarea id="note" name="note" rows="2" maxlength="500"></textarea>
                            </div>
                            <button class="btn btn--ghost btn--block btn--sm" type="submit">Tell us about the transfer</button>
                            <p class="hint">
                                We confirm the funds before marking the invoice paid, so your services stay active in the meantime.
                            </p>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        <?php elseif ((string) $invoice['status'] === 'paid'): ?>
            <div class="card">
                <div class="card__body center">
                    <div class="empty__icon" style="margin:0 auto .8rem;background:var(--success-soft);color:var(--success)">&#10003;</div>
                    <h3 style="font-size:1rem">Paid in full</h3>
                    <p class="small muted mb-2">Thank you. A receipt was emailed to you.</p>
                    <a class="btn btn--ghost btn--sm" href="<?= e(url('/client/invoices/' . $invoiceId . '/pdf')) ?>">Download PDF</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($payments !== []): ?>
            <div class="card">
                <div class="card__head"><h3>Payments received</h3></div>
                <div class="card__body">
                    <table class="kv">
                        <tbody>
                        <?php foreach ($payments as $payment): ?>
                            <tr>
                                <th>
                                    <?= e(format_date((string) ($payment['paid_at'] ?? $payment['created_at']))) ?>
                                    <div class="tiny muted"><?= e(ucfirst((string) $payment['gateway'])) ?></div>
                                </th>
                                <td class="right">
                                    <strong><?= e(money((float) $payment['amount'], (string) $payment['currency'])) ?></strong>
                                    <?php if ((float) $payment['refunded_amount'] > 0): ?>
                                        <div class="tiny" style="color:var(--danger)">
                                            &minus;<?= e(money((float) $payment['refunded_amount'], (string) $payment['currency'])) ?> refunded
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
    @media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }
</style>
