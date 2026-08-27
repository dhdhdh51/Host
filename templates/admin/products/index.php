<?php
/**
 * @var App\Core\Paginator $paginator
 * @var string $search
 * @var string $status
 */
use App\Core\Auth;
?>
<div class="card">
    <form method="get" action="<?= e(url('/admin/products')) ?>" class="filters">
        <div class="field field--wide">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Product name or CyberPanel package">
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <?php foreach (['' => 'All', 'active' => 'Active', 'hidden' => 'Hidden', 'retired' => 'Retired'] as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-row">
            <button class="btn btn--sm" type="submit">Search</button>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('/admin/products')) ?>">Reset</a>
            <?php if (Auth::can('products.manage')): ?>
                <a class="btn btn--sm" href="<?= e(url('/admin/products/create')) ?>">New product</a>
            <?php endif; ?>
        </div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">&#128230;</div>
                <h3>No products yet</h3>
                <p>A product is a hosting plan mapped to a CyberPanel package. Create one to start selling.</p>
                <?php if (Auth::can('products.manage')): ?>
                    <a class="btn" href="<?= e(url('/admin/products/create')) ?>">Create your first product</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead>
                    <tr><th>Product</th><th>Category</th><th>CyberPanel package</th><th>Server</th>
                        <th class="right">From</th><th class="right">Live</th><th>Status</th><th class="actions"></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paginator->items as $product): ?>
                        <tr>
                            <td data-label="Product">
                                <a href="<?= e(url('/admin/products/' . (int) $product['id'])) ?>">
                                    <strong><?= e((string) $product['name']) ?></strong>
                                </a>
                                <?php if ((int) $product['is_featured'] === 1): ?>
                                    <span class="badge badge--info">Featured</span>
                                <?php endif; ?>
                                <?php if ((int) $product['auto_provision'] === 0): ?>
                                    <div class="tiny" style="color:var(--warning)">Manual setup</div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Category"><?= e((string) ($product['category_name'] ?? '—')) ?></td>
                            <td data-label="CyberPanel package">
                                <?php if (($product['cyberpanel_package'] ?? '') !== ''): ?>
                                    <code><?= e((string) $product['cyberpanel_package']) ?></code>
                                <?php else: ?>
                                    <span class="badge badge--danger">Not mapped</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Server"><?= e((string) ($product['server_name'] ?? 'Auto-select')) ?></td>
                            <td data-label="From" class="right">
                                <?= $product['min_price'] !== null ? e(money((float) $product['min_price'])) : '<span class="muted">No price</span>' ?>
                            </td>
                            <td data-label="Live" class="right"><?= e((string) (int) $product['active_services']) ?></td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $product['status'])) ?>">
                                    <?= e(human_status((string) $product['status'])) ?>
                                </span>
                            </td>
                            <td class="actions" data-label="">
                                <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/products/' . (int) $product['id'])) ?>">Edit</a>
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
