<?php
/**
 * @var App\Core\Paginator  $paginator
 * @var string              $search
 * @var string              $status
 * @var array<string,mixed> $stats
 */
use App\Core\Auth;
$statuses = ['' => 'All', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue', 'partially_paid' => 'Partially paid',
             'paid' => 'Paid', 'refunded' => 'Refunded', 'cancelled' => 'Cancelled', 'draft' => 'Draft'];
?>
<div class="stats">
    <div class="stat stat--accent"><div class="stat__label">Collected this month</div>
        <div class="stat__value"><?= e(money((float) $stats['revenue_this_month'])) ?></div></div>
    <a class="stat stat--danger" href="<?= e(url('/admin/invoices?status=overdue')) ?>">
        <div class="stat__label">Overdue</div><div class="stat__value"><?= e((string) $stats['overdue']) ?></div></a>
    <a class="stat stat--warning" href="<?= e(url('/admin/invoices?status=unpaid')) ?>">
        <div class="stat__label">Unpaid</div><div class="stat__value"><?= e((string) $stats['unpaid']) ?></div></a>
    <div class="stat"><div class="stat__label">Total outstanding</div>
        <div class="stat__value"><?= e(money((float) $stats['outstanding'])) ?></div></div>
</div>

<div class="card">
    <form method="get" action="<?= e(url('/admin/invoices')) ?>" class="filters">
        <div class="field field--wide">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Invoice number, email or transaction id">
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-row">
            <button class="btn btn--sm" type="submit">Search</button>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/invoices')) ?>">Reset</a>
            <?php if (Auth::can('invoices.manage')): ?>
                <a class="btn btn--sm" href="<?= e(url('/admin/invoices/create')) ?>">New invoice</a>
            <?php endif; ?>
        </div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#129534;</div>
                <h3>No invoices found</h3>
                <p>Invoices are raised automatically at checkout and before each renewal.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Invoice</th><th>Customer</th><th>Due</th><th class="right">Total</th>
                        <th class="right">Balance</th><th>Status</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $invoice): ?>
                        <tr>
                            <td data-label="Invoice">
                                <a href="<?= e(url('/admin/invoices/' . (int) $invoice['id'])) ?>">
                                    <strong><?= e((string) $invoice['invoice_number']) ?></strong>
                                </a>
                                <?php if ((int) $invoice['is_renewal'] === 1): ?><span class="badge badge--muted">Renewal</span><?php endif; ?>
                            </td>
                            <td data-label="Customer" class="small">
                                <a href="<?= e(url('/admin/customers/' . (int) $invoice['user_id'])) ?>">
                                    <?= e(trim(((string) $invoice['first_name']) . ' ' . ((string) $invoice['last_name']))) ?>
                                </a>
                                <div class="tiny muted"><?= e((string) $invoice['email']) ?></div>
                            </td>
                            <td data-label="Due" class="small nowrap">
                                <?= e(format_date((string) $invoice['due_date'])) ?>
                                <?php if ((string) $invoice['status'] === 'overdue'): ?>
                                    <div class="tiny" style="color:var(--danger)">
                                        <?= e((string) max(0, (int) floor((time() - strtotime((string) $invoice['due_date'])) / 86400))) ?> days late
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Total" class="right"><?= e(money((float) $invoice['total'], (string) $invoice['currency'])) ?></td>
                            <td data-label="Balance" class="right"><?= e(money((float) $invoice['balance'], (string) $invoice['currency'])) ?></td>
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
            <?= view('partials/pagination', ['paginator' => $paginator]) ?>
        <?php endif; ?>
    </div>
</div>
