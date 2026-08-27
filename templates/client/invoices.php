<?php
/**
 * @var App\Core\Paginator $paginator
 * @var string             $status
 */
$statuses = ['' => 'All invoices', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue', 'partially_paid' => 'Partially paid',
             'paid' => 'Paid', 'refunded' => 'Refunded', 'cancelled' => 'Cancelled'];
?>
<div class="card">
    <form method="get" action="<?= e(url('/client/invoices')) ?>" class="filters">
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status" onchange="this.form.submit()">
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-row"><button class="btn btn--ghost btn--sm" type="submit">Filter</button></div>
    </form>

    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#128179;</div>
                <h3>No invoices to show</h3>
                <p>Invoices appear here when you place an order and before each renewal.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr>
                        <th>Invoice</th><th>Issued</th><th>Due</th>
                        <th class="right">Total</th><th class="right">Balance</th><th>Status</th><th class="actions"></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $invoice): ?>
                        <tr>
                            <td data-label="Invoice">
                                <a href="<?= e(url('/client/invoices/' . (int) $invoice['id'])) ?>">
                                    <strong><?= e((string) $invoice['invoice_number']) ?></strong>
                                </a>
                                <?php if ((int) $invoice['is_renewal'] === 1): ?>
                                    <span class="badge badge--muted">Renewal</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Issued"><?= e(format_date((string) $invoice['issue_date'])) ?></td>
                            <td data-label="Due"><?= e(format_date((string) $invoice['due_date'])) ?></td>
                            <td data-label="Total" class="right"><?= e(money((float) $invoice['total'], (string) $invoice['currency'])) ?></td>
                            <td data-label="Balance" class="right"><?= e(money((float) $invoice['balance'], (string) $invoice['currency'])) ?></td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $invoice['status'])) ?>">
                                    <?= e(human_status((string) $invoice['status'])) ?>
                                </span>
                            </td>
                            <td class="actions" data-label="">
                                <?php if (round((float) $invoice['balance'], 2) > 0 && !in_array((string) $invoice['status'], ['cancelled','refunded'], true)): ?>
                                    <a class="btn btn--sm" href="<?= e(url('/client/invoices/' . (int) $invoice['id'])) ?>">Pay</a>
                                <?php else: ?>
                                    <a class="btn btn--sm btn--ghost" href="<?= e(url('/client/invoices/' . (int) $invoice['id'])) ?>">View</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= view('partials/pagination', ['paginator' => $paginator]) ?>
        <?php endif; ?>
    </div>
</div>
