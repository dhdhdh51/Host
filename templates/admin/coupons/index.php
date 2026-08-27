<?php /** @var App\Core\Paginator $paginator @var string $search */ ?>
<div class="card">
    <form method="get" action="<?= e(url('/admin/coupons')) ?>" class="filters">
        <div class="field field--wide">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Code or description">
        </div>
        <div class="btn-row">
            <button class="btn btn--sm" type="submit">Search</button>
            <a class="btn btn--sm" href="<?= e(url('/admin/coupons/create')) ?>">New coupon</a>
        </div>
    </form>
    <div class="card__body card__body--flush">
        <?php if ($paginator->isEmpty()): ?>
            <div class="empty">
                <div class="empty__icon">%</div>
                <h3>No coupons yet</h3>
                <p>Create a discount code with usage limits, date windows and product restrictions.</p>
                <a class="btn" href="<?= e(url('/admin/coupons/create')) ?>">Create a coupon</a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data stack">
                    <thead><tr><th>Code</th><th>Discount</th><th>Window</th><th>Used</th><th>Status</th><th class="actions"></th></tr></thead>
                    <tbody>
                    <?php foreach ($paginator->items as $coupon): ?>
                        <tr>
                            <td data-label="Code">
                                <a href="<?= e(url('/admin/coupons/' . (int) $coupon['id'])) ?>"><strong><code><?= e((string) $coupon['code']) ?></code></strong></a>
                                <?php if (($coupon['description'] ?? '') !== ''): ?>
                                    <div class="tiny muted"><?= e((string) $coupon['description']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Discount">
                                <?= (string) $coupon['discount_type'] === 'percentage'
                                    ? e(rtrim(rtrim(number_format((float) $coupon['discount_value'], 2), '0'), '.')) . '%'
                                    : e(money((float) $coupon['discount_value'])) ?>
                                <?php if ($coupon['max_discount'] !== null && (float) $coupon['max_discount'] > 0): ?>
                                    <div class="tiny muted">max <?= e(money((float) $coupon['max_discount'])) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Window" class="small">
                                <?= e(format_date((string) ($coupon['starts_at'] ?? ''))) ?>
                                &rarr; <?= e(format_date((string) ($coupon['expires_at'] ?? ''))) ?>
                            </td>
                            <td data-label="Used">
                                <?= e((string) (int) $coupon['used_count']) ?><?= (int) $coupon['usage_limit'] > 0 ? ' / ' . e((string) (int) $coupon['usage_limit']) : '' ?>
                            </td>
                            <td data-label="Status">
                                <span class="badge badge--<?= e(status_badge((string) $coupon['status'])) ?>"><?= e(human_status((string) $coupon['status'])) ?></span>
                            </td>
                            <td class="actions" data-label="">
                                <a class="btn btn--sm btn--ghost" href="<?= e(url('/admin/coupons/' . (int) $coupon['id'])) ?>">Edit</a>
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
