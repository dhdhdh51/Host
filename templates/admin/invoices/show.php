<?php
/**
 * @var array<string,mixed>       $invoice
 * @var list<array<string,mixed>> $items
 * @var list<array<string,mixed>> $payments
 * @var list<array<string,mixed>> $transactions
 * @var bool                      $canManage
 * @var bool                      $canPay
 */
$invoiceId = (int) $invoice['id'];
$currency  = (string) $invoice['currency'];
$balance   = round((float) $invoice['balance'], 2);
$settled   = in_array((string) $invoice['status'], ['paid', 'cancelled', 'refunded'], true);
?>
<p class="small"><a href="<?= e(url('/admin/invoices')) ?>">&larr; All invoices</a></p>

<div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.55fr) minmax(0,1fr);align-items:start" class="cart-grid">
    <div>
        <div class="card">
            <div class="card__head">
                <h2>Invoice <?= e((string) $invoice['invoice_number']) ?></h2>
                <span class="badge badge--<?= e(status_badge((string) $invoice['status'])) ?>">
                    <?= e(human_status((string) $invoice['status'])) ?>
                </span>
                <div class="grow"></div>
                <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/invoices/' . $invoiceId . '/pdf')) ?>">PDF</a>
            </div>
            <div class="card__body card__body--flush">
                <div class="table-wrap">
                    <table class="data stack">
                        <thead>
                        <tr><th>Description</th><th>Type</th><th class="right">Amount</th><th class="right">Tax</th><th class="right">Total</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td data-label="Description">
                                    <?= e((string) $item['description']) ?>
                                    <?php if (($item['domain'] ?? '') !== ''): ?>
                                        <div class="tiny muted"><?= e((string) $item['domain']) ?></div>
                                    <?php endif; ?>
                                    <?php if (($item['period_start'] ?? '') !== ''): ?>
                                        <div class="tiny muted">
                                            <?= e(format_date((string) $item['period_start'])) ?>
                                            &ndash; <?= e(format_date((string) ($item['period_end'] ?? ''))) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Type"><span class="badge badge--muted"><?= e(human_status((string) $item['type'])) ?></span></td>
                                <td data-label="Amount" class="right"><?= e(money((float) $item['unit_amount'], $currency)) ?></td>
                                <td data-label="Tax" class="right"><?= e(money((float) $item['tax_amount'], $currency)) ?></td>
                                <td data-label="Total" class="right"><?= e(money((float) $item['total'], $currency)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card__foot">
                <div class="summary" style="max-width:330px;margin-left:auto">
                    <div class="summary__row"><span>Subtotal</span><span><?= e(money((float) $invoice['subtotal'], $currency)) ?></span></div>
                    <?php if ((float) $invoice['discount'] > 0): ?>
                        <div class="summary__row summary__row--discount"><span>Discount</span><span>&minus;<?= e(money((float) $invoice['discount'], $currency)) ?></span></div>
                    <?php endif; ?>
                    <?php if ((float) $invoice['tax'] > 0): ?>
                        <div class="summary__row"><span>Tax</span><span><?= e(money((float) $invoice['tax'], $currency)) ?></span></div>
                    <?php endif; ?>
                    <div class="summary__row summary__row--total"><span>Total</span><span><?= e(money((float) $invoice['total'], $currency)) ?></span></div>
                    <div class="summary__row"><span>Paid</span><span><?= e(money((float) $invoice['paid_amount'], $currency)) ?></span></div>
                    <?php if ((float) $invoice['refunded_amount'] > 0): ?>
                        <div class="summary__row"><span>Refunded</span><span><?= e(money((float) $invoice['refunded_amount'], $currency)) ?></span></div>
                    <?php endif; ?>
                    <div class="summary__row strong"><span>Balance</span><span><?= e(money($balance, $currency)) ?></span></div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card__head"><h3>Payments</h3></div>
            <div class="card__body card__body--flush">
                <?php if ($payments === []): ?>
                    <div class="empty" style="padding:2rem"><p class="mb-0">No payments recorded against this invoice.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead>
                            <tr><th>Date</th><th>Gateway</th><th>Reference</th><th class="right">Amount</th><th>Status</th><th class="actions"></th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td data-label="Date" class="small nowrap"><?= e(format_date((string) ($payment['paid_at'] ?? $payment['created_at']), true)) ?></td>
                                    <td data-label="Gateway"><?= e(ucfirst((string) $payment['gateway'])) ?></td>
                                    <td data-label="Reference" class="small break"><code><?= e((string) $payment['transaction_id']) ?></code>
                                        <?php if (($payment['recorded_by_name'] ?? '') !== ''): ?>
                                            <div class="tiny muted">Recorded by <?= e((string) $payment['recorded_by_name']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Amount" class="right">
                                        <?= e(money((float) $payment['amount'], (string) $payment['currency'])) ?>
                                        <?php if ((float) $payment['refunded_amount'] > 0): ?>
                                            <div class="tiny" style="color:var(--danger)">&minus;<?= e(money((float) $payment['refunded_amount'], (string) $payment['currency'])) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Status">
                                        <span class="badge badge--<?= e(status_badge((string) $payment['status'])) ?>">
                                            <?= e(human_status((string) $payment['status'])) ?>
                                        </span>
                                    </td>
                                    <td class="actions" data-label="">
                                        <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/payments/' . (int) $payment['id'])) ?>">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($transactions !== []): ?>
            <div class="card">
                <div class="card__head"><h3>Gateway transaction trail</h3></div>
                <div class="card__body card__body--flush">
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead><tr><th>When</th><th>Gateway</th><th>Type</th><th>Status</th><th>Reference</th><th>Message</th></tr></thead>
                            <tbody>
                            <?php foreach ($transactions as $transaction): ?>
                                <tr>
                                    <td data-label="When" class="small nowrap"><?= e(format_date((string) $transaction['created_at'], true)) ?></td>
                                    <td data-label="Gateway"><?= e(ucfirst((string) $transaction['gateway'])) ?></td>
                                    <td data-label="Type"><span class="badge badge--muted"><?= e(human_status((string) $transaction['type'])) ?></span></td>
                                    <td data-label="Status" class="small"><?= e((string) $transaction['status']) ?></td>
                                    <td data-label="Reference" class="small break">
                                        <?php if (($transaction['gateway_payment_id'] ?? '') !== ''): ?>
                                            <code><?= e((string) $transaction['gateway_payment_id']) ?></code>
                                        <?php elseif (($transaction['gateway_order_id'] ?? '') !== ''): ?>
                                            <code><?= e((string) $transaction['gateway_order_id']) ?></code>
                                        <?php else: ?>
                                            <span class="muted">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Message" class="small"><?= e(substr((string) ($transaction['message'] ?? ''), 0, 140)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card__foot small muted">
                    Every payment attempt is recorded with an idempotency key, so a repeated gateway callback can never
                    credit this invoice twice.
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
                            <a href="<?= e(url('/admin/customers/' . (int) $invoice['user_id'])) ?>">
                                <?= e(trim(((string) $invoice['first_name']) . ' ' . ((string) $invoice['last_name']))) ?>
                            </a>
                        </td>
                    </tr>
                    <tr><th>Email</th><td class="small"><?= e((string) $invoice['email']) ?></td></tr>
                    <tr><th>Issued</th><td><?= e(format_date((string) $invoice['issue_date'])) ?></td></tr>
                    <tr><th>Due</th><td><?= e(format_date((string) $invoice['due_date'])) ?></td></tr>
                    <?php if (($invoice['order_number'] ?? '') !== ''): ?>
                        <tr><th>Order</th><td><?= e((string) $invoice['order_number']) ?></td></tr>
                    <?php endif; ?>
                    <tr><th>Reminders sent</th><td><?= e((string) (int) $invoice['reminders_sent']) ?></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($canPay && !$settled && $balance > 0): ?>
            <div class="card">
                <div class="card__head"><h3>Record a payment</h3></div>
                <div class="card__body">
                    <form method="post" action="<?= e(url('/admin/invoices/' . $invoiceId . '/payment')) ?>">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label for="amount">Amount <span class="req">*</span></label>
                            <input id="amount" name="amount" type="number" step="0.01" min="0.01" required
                                   value="<?= e(number_format($balance, 2, '.', '')) ?>">
                        </div>
                        <div class="field">
                            <label for="method">Method <span class="req">*</span></label>
                            <select id="method" name="method" required>
                                <option value="manual">Bank transfer / manual</option>
                                <option value="cash">Cash</option>
                                <option value="cheque">Cheque</option>
                                <option value="credit">Account credit</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="reference">Reference</label>
                            <input id="reference" name="reference" type="text" maxlength="120" placeholder="UTR / receipt number">
                            <div class="hint">Left blank, we generate a unique reference so the payment stays traceable.</div>
                        </div>
                        <div class="field">
                            <label for="notes">Notes</label>
                            <textarea id="notes" name="notes" rows="2" maxlength="500"></textarea>
                        </div>
                        <button class="btn btn--block" type="submit"
                                data-confirm="Record this payment? If the invoice becomes fully paid, hosting will be provisioned or reactivated automatically.">
                            Record payment
                        </button>
                        <p class="hint">
                            Recording a full payment queues provisioning for a new order, or reactivation for a suspended
                            service - exactly as a gateway payment would.
                        </p>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canManage): ?>
            <div class="card">
                <div class="card__head"><h3>Actions</h3></div>
                <div class="card__body">
                    <?php if (!$settled): ?>
                        <form method="post" action="<?= e(url('/admin/invoices/' . $invoiceId . '/remind')) ?>" class="mb-2">
                            <?= csrf_field() ?>
                            <button class="btn btn--ghost btn--block btn--sm" type="submit">Send payment reminder</button>
                        </form>
                        <button class="btn btn--danger btn--block btn--sm" type="button" data-modal-open="cancel-invoice">
                            Cancel invoice
                        </button>
                    <?php elseif ((string) $invoice['status'] === 'cancelled'): ?>
                        <form method="post" action="<?= e(url('/admin/invoices/' . $invoiceId . '/reopen')) ?>">
                            <?= csrf_field() ?>
                            <button class="btn btn--ghost btn--block btn--sm" type="submit">Reopen invoice</button>
                        </form>
                    <?php else: ?>
                        <p class="small muted mb-0">This invoice is settled. Refunds are issued from the payment record.</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canManage && !$settled): ?>
    <div class="modal" id="cancel-invoice">
        <div class="modal__mask"></div>
        <div class="modal__panel">
            <form method="post" action="<?= e(url('/admin/invoices/' . $invoiceId . '/cancel')) ?>">
                <?= csrf_field() ?>
                <div class="modal__head"><h3>Cancel invoice</h3><button class="modal__close" type="button" data-modal-close>&times;</button></div>
                <div class="modal__body">
                    <p class="small">
                        Only invoices with no recorded payment can be cancelled. The customer can no longer pay it and it
                        drops out of the overdue and suspension logic.
                    </p>
                    <div class="field">
                        <label for="invoice-cancel-reason">Reason <span class="req">*</span></label>
                        <input id="invoice-cancel-reason" name="reason" type="text" maxlength="255" required>
                    </div>
                </div>
                <div class="modal__foot">
                    <button class="btn btn--ghost" type="button" data-modal-close>Keep invoice</button>
                    <button class="btn btn--danger" type="submit">Cancel invoice</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
