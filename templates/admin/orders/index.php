<?php
/**
 * @var App\Core\Paginator  $paginator
 * @var string              $search
 * @var string              $status
 * @var array<string,int>   $stats
 * @var array<string,string> $statuses
 */
?>
<div class="stats">
    <a class="stat stat--warning" href="<?= e(url('/admin/orders?status=awaiting_payment')) ?>">
        <div class="stat__label">Awaiting payment</div><div class="stat__value"><?= e((string) $stats['awaiting_payment']) ?></div></a>
    <a class="stat" href="<?= e(url('/admin/orders?status=processing')) ?>">
        <div class="stat__label">Processing</div><div class="stat__value"><?= e((string) $stats['processing']) ?></div></a>
    <a class="stat stat--success" href="<?= e(url('/admin/orders?status=active')) ?>">
        <div class="stat__label">Active</div><div class="stat__value"><?= e((string) $stats['active']) ?></div></a>
    <a class="stat stat--danger" href="<?= e(url('/admin/orders?status=fraud_review')) ?>">
        <div class="stat__label">Fraud review</div><div class="stat__value"><?= e((string) $stats['fraud_review']) ?></div></a>
    <div class="stat stat--accent"><div class="stat__label">Placed today</div><div class="stat__value"><?= e((string) $stats['today']) ?></div></div>
</div>

<div class="card">
    <form method="get" action="<?= e(url('/admin/orders')) ?>" class="filters">
        <div class="field field--wide">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Order number, email, name or domain">
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-row">
            <button class="btn btn--sm" type="submit">Search</button>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/orders')) ?>">Reset</a>
        </div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#128230;</div>
                <h3>No orders found</h3>
                <p><?= $search !== '' || $status !== '' ? 'Try clearing the filters.' : 'Orders appear here as customers place them.' ?></p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Order</th><th>Customer</th><th>Domains</th><th class="right">Total</th>
                        <th>Status</th><th>Setup</th><th>Placed</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $order): ?>
                        <tr>
                            <td data-label="Order">
                                <a href="<?= e(url('/admin/orders/' . (int) $order['id'])) ?>">
                                    <strong><?= e((string) $order['order_number']) ?></strong>
                                </a>
                                <?php if (($order['invoice_number'] ?? '') !== ''): ?>
                                    <div class="tiny muted"><?= e((string) $order['invoice_number']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Customer" class="small">
                                <?= e(trim(((string) $order['first_name']) . ' ' . ((string) $order['last_name']))) ?>
                                <div class="tiny muted"><?= e((string) $order['email']) ?></div>
                            </td>
                            <td data-label="Domains" class="small"><?= e((string) ($order['domains'] ?? '—')) ?></td>
                            <td data-label="Total" class="right"><?= e(money((float) $order['total'], (string) $order['currency'])) ?></td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $order['status'])) ?>">
                                    <?= e(human_status((string) $order['status'])) ?>
                                </span>
                            </td>
                            <td data-label="Setup">
                                <span class="badge badge--<?= e(status_badge((string) $order['provisioning_status'])) ?>">
                                    <?= e(human_status((string) $order['provisioning_status'])) ?>
                                </span>
                            </td>
                            <td data-label="Placed" class="small nowrap"><?= e(format_date((string) $order['created_at'])) ?></td>
                            <td class="actions" data-label="">
                                <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/orders/' . (int) $order['id'])) ?>">Open</a>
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
