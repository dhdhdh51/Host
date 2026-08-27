<?php
/**
 * @var App\Core\Paginator $paginator
 * @var string             $search
 * @var string             $status
 * @var array<string,int>  $stats
 */
use App\Core\Auth;
$statuses = ['' => 'All statuses', 'active' => 'Active', 'pending' => 'Pending', 'inactive' => 'Inactive',
             'suspended' => 'Suspended', 'closed' => 'Closed'];
?>
<div class="stats">
    <div class="stat"><div class="stat__label">Total</div><div class="stat__value"><?= e(number_format($stats['total'])) ?></div></div>
    <div class="stat stat--success"><div class="stat__label">Active</div><div class="stat__value"><?= e(number_format($stats['active'])) ?></div></div>
    <div class="stat stat--warning"><div class="stat__label">Pending</div><div class="stat__value"><?= e(number_format($stats['pending'])) ?></div></div>
    <div class="stat stat--danger"><div class="stat__label">Suspended</div><div class="stat__value"><?= e(number_format($stats['suspended'])) ?></div></div>
    <div class="stat stat--accent"><div class="stat__label">New this month</div><div class="stat__value"><?= e(number_format($stats['new_this_month'])) ?></div></div>
</div>

<div class="card">
    <form method="get" action="<?= e(url('/admin/customers')) ?>" class="filters">
        <div class="field field--wide">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Name, email or company">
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
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/customers')) ?>">Reset</a>
            <?php if (Auth::can('customers.edit')): ?>
                <a class="btn btn--sm" href="<?= e(url('/admin/customers/create')) ?>">Add customer</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#128100;</div>
                <h3>No customers found</h3>
                <p><?= $search !== '' || $status !== '' ? 'Try a different search or clear the filters.' : 'Customers appear here as soon as they register.' ?></p>
                <?php if ($search !== '' || $status !== ''): ?>
                    <a class="btn btn--ghost" href="<?= e(url('/admin/customers')) ?>">Clear filters</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Customer</th><th>Contact</th><th>Status</th><th class="right">Services</th>
                        <th class="right">Due</th><th class="right">Lifetime</th><th>Joined</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $customer): ?>
                        <tr>
                            <td data-label="Customer">
                                <a href="<?= e(url('/admin/customers/' . (int) $customer['id'])) ?>">
                                    <strong><?= e(trim(((string) $customer['first_name']) . ' ' . ((string) $customer['last_name']))) ?></strong>
                                </a>
                                <?php if (($customer['company'] ?? '') !== ''): ?>
                                    <div class="tiny muted"><?= e((string) $customer['company']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Contact" class="small">
                                <?= e((string) $customer['email']) ?>
                                <?php if ($customer['email_verified_at'] === null): ?>
                                    <span class="badge badge--warning">Unverified</span>
                                <?php endif; ?>
                                <?php if (($customer['phone'] ?? '') !== ''): ?>
                                    <div class="tiny muted"><?= e((string) $customer['phone']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $customer['status'])) ?>">
                                    <?= e(human_status((string) $customer['status'])) ?>
                                </span>
                            </td>
                            <td data-label="Services" class="right"><?= e((string) (int) $customer['active_services']) ?></td>
                            <td data-label="Due" class="right">
                                <?php if ((int) $customer['due_invoices'] > 0): ?>
                                    <span class="badge badge--danger"><?= e((string) (int) $customer['due_invoices']) ?></span>
                                <?php else: ?>
                                    <span class="muted">0</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Lifetime" class="right"><?= e(money((float) $customer['lifetime_value'])) ?></td>
                            <td data-label="Joined" class="small"><?= e(format_date((string) $customer['created_at'])) ?></td>
                            <td class="actions" data-label="">
                                <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/customers/' . (int) $customer['id'])) ?>">Open</a>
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
