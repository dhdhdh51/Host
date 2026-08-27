<?php
/**
 * @var App\Core\Paginator $paginator
 * @var string $search
 * @var string $status
 * @var array<string,int> $stats
 * @var list<array<string,mixed>> $servers
 * @var list<array<string,mixed>> $products
 * @var int $serverId
 * @var int $productId
 */
$statuses = ['' => 'All statuses', 'active' => 'Active', 'provisioning' => 'Provisioning', 'pending' => 'Pending',
             'suspended' => 'Suspended', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'terminated' => 'Terminated'];
?>
<div class="stats">
    <a class="stat stat--success" href="<?= e(url('/admin/services?status=active')) ?>">
        <div class="stat__label">Active</div><div class="stat__value"><?= e(number_format($stats['active'])) ?></div></a>
    <a class="stat stat--danger" href="<?= e(url('/admin/services?status=suspended')) ?>">
        <div class="stat__label">Suspended</div><div class="stat__value"><?= e(number_format($stats['suspended'])) ?></div></a>
    <a class="stat stat--warning" href="<?= e(url('/admin/services?status=provisioning')) ?>">
        <div class="stat__label">Provisioning</div><div class="stat__value"><?= e(number_format($stats['provisioning'])) ?></div></a>
    <a class="stat stat--danger" href="<?= e(url('/admin/services?status=failed')) ?>">
        <div class="stat__label">Failed setup</div><div class="stat__value"><?= e(number_format($stats['failed'])) ?></div></a>
    <div class="stat"><div class="stat__label">Total</div><div class="stat__value"><?= e(number_format($stats['total'])) ?></div></div>
</div>

<div class="card">
    <form method="get" action="<?= e(url('/admin/services')) ?>" class="filters">
        <div class="field field--wide">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Domain, username, customer or email">
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="server_id">Server</label>
            <select id="server_id" name="server_id">
                <option value="">All servers</option>
                <?php foreach ($servers as $server): ?>
                    <option value="<?= e((string) (int) $server['id']) ?>" <?= $serverId === (int) $server['id'] ? 'selected' : '' ?>>
                        <?= e((string) $server['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="product_id">Product</label>
            <select id="product_id" name="product_id">
                <option value="">All products</option>
                <?php foreach ($products as $product): ?>
                    <option value="<?= e((string) (int) $product['id']) ?>" <?= $productId === (int) $product['id'] ? 'selected' : '' ?>>
                        <?= e((string) $product['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-row">
            <button class="btn btn--sm" type="submit">Filter</button>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/services')) ?>">Reset</a>
        </div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#127760;</div>
                <h3>No services found</h3>
                <p>Services are created when a customer orders hosting.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Domain</th><th>Customer</th><th>Product</th><th>Server</th><th>Status</th>
                        <th>Next due</th><th class="right">Amount</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $service): ?>
                        <tr>
                            <td data-label="Domain">
                                <a href="<?= e(url('/admin/services/' . (int) $service['id'])) ?>">
                                    <strong><?= e((string) $service['domain']) ?></strong>
                                </a>
                                <?php if (($service['username'] ?? '') !== ''): ?>
                                    <div class="tiny muted"><?= e((string) $service['username']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Customer" class="small">
                                <a href="<?= e(url('/admin/customers/' . (int) $service['user_id'])) ?>">
                                    <?= e(trim(((string) $service['first_name']) . ' ' . ((string) $service['last_name']))) ?>
                                </a>
                            </td>
                            <td data-label="Product"><?= e((string) ($service['product_name'] ?? '—')) ?></td>
                            <td data-label="Server" class="small"><?= e((string) ($service['server_name'] ?? 'Unassigned')) ?></td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $service['status'])) ?>">
                                    <?= e(human_status((string) $service['status'])) ?>
                                </span>
                                <?php if ((string) $service['provisioning_status'] === 'failed'): ?>
                                    <div class="tiny" style="color:var(--danger)">Setup failed</div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Next due" class="small nowrap"><?= e(format_date((string) ($service['next_due_date'] ?? ''))) ?></td>
                            <td data-label="Amount" class="right"><?= e(money((float) $service['amount'], (string) $service['currency'])) ?></td>
                            <td class="actions" data-label="">
                                <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/services/' . (int) $service['id'])) ?>">Manage</a>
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
