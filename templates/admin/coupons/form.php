<?php
/**
 * @var array<string,mixed>|null   $coupon
 * @var list<array<string,mixed>>  $products
 * @var list<int>                  $selected
 * @var list<array<string,mixed>>  $usages
 * @var array<string,string>       $cycles
 * @var list<string>               $selectedCycles
 */
$isNew  = $coupon === null;
$action = $isNew ? url('/admin/coupons') : url('/admin/coupons/' . (int) $coupon['id']);
$v = static function (string $k, string $d = '') use ($coupon): string {
    $old = old($k, null);
    return $old !== null && $old !== '' ? (string) $old : (string) ($coupon[$k] ?? $d);
};
$dt = static fn (?string $value): string => ($value === null || $value === '') ? '' : substr((string) $value, 0, 10);
?>
<p class="small"><a href="<?= e(url('/admin/coupons')) ?>">&larr; All coupons</a></p>

<form method="post" action="<?= e($action) ?>">
    <?= csrf_field() ?>
    <div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);align-items:start" class="cart-grid">
        <div>
            <div class="card">
                <div class="card__head"><h2><?= $isNew ? 'New coupon' : e((string) $coupon['code']) ?></h2></div>
                <div class="card__body">
                    <div class="form-grid">
                        <div class="field">
                            <label for="code">Coupon code <span class="req">*</span></label>
                            <input id="code" name="code" type="text" maxlength="60" required style="text-transform:uppercase"
                                   value="<?= e($v('code')) ?>" placeholder="WELCOME20">
                            <div class="hint">Letters, numbers, dashes and underscores only.</div>
                        </div>
                        <div class="field">
                            <label for="status">Status <span class="req">*</span></label>
                            <select id="status" name="status" required>
                                <option value="active" <?= $v('status', 'active') === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= $v('status') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="field full">
                            <label for="description">Description</label>
                            <input id="description" name="description" type="text" maxlength="255" value="<?= e($v('description')) ?>">
                        </div>
                        <div class="field">
                            <label for="discount_type">Discount type <span class="req">*</span></label>
                            <select id="discount_type" name="discount_type" required>
                                <option value="percentage" <?= $v('discount_type', 'percentage') === 'percentage' ? 'selected' : '' ?>>Percentage</option>
                                <option value="fixed" <?= $v('discount_type') === 'fixed' ? 'selected' : '' ?>>Fixed amount</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="discount_value">Value <span class="req">*</span></label>
                            <input id="discount_value" name="discount_value" type="number" step="0.01" min="0.01" required
                                   value="<?= e($v('discount_value', '10.00')) ?>">
                        </div>
                        <div class="field">
                            <label for="max_discount">Maximum discount</label>
                            <input id="max_discount" name="max_discount" type="number" step="0.01" min="0"
                                   value="<?= e($coupon !== null && $coupon['max_discount'] !== null ? number_format((float) $coupon['max_discount'], 2, '.', '') : '') ?>">
                            <div class="hint">Caps a percentage discount. Leave empty for no cap.</div>
                        </div>
                        <div class="field">
                            <label for="min_order_amount">Minimum order</label>
                            <input id="min_order_amount" name="min_order_amount" type="number" step="0.01" min="0"
                                   value="<?= e($v('min_order_amount', '0.00')) ?>">
                        </div>
                        <div class="field">
                            <label for="starts_at">Starts</label>
                            <input id="starts_at" name="starts_at" type="date" value="<?= e($dt($coupon['starts_at'] ?? null)) ?>">
                        </div>
                        <div class="field">
                            <label for="expires_at">Expires</label>
                            <input id="expires_at" name="expires_at" type="date" value="<?= e($dt($coupon['expires_at'] ?? null)) ?>">
                        </div>
                        <div class="field">
                            <label for="usage_limit">Total uses</label>
                            <input id="usage_limit" name="usage_limit" type="number" min="0" value="<?= e($v('usage_limit', '0')) ?>">
                            <div class="hint">0 means unlimited.</div>
                        </div>
                        <div class="field">
                            <label for="per_user_limit">Uses per customer</label>
                            <input id="per_user_limit" name="per_user_limit" type="number" min="0" value="<?= e($v('per_user_limit', '1')) ?>">
                            <div class="hint">0 means unlimited.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card__head"><h3>Restrictions</h3></div>
                <div class="card__body">
                    <div class="field">
                        <label for="applies_to">Applies to</label>
                        <select id="applies_to" name="applies_to" required>
                            <option value="all" <?= $v('applies_to', 'all') === 'all' ? 'selected' : '' ?>>All products</option>
                            <option value="selected" <?= $v('applies_to') === 'selected' ? 'selected' : '' ?>>Only the products ticked below</option>
                        </select>
                    </div>

                    <label>Products</label>
                    <div style="max-height:220px;overflow-y:auto;border:1px solid var(--line);border-radius:var(--radius-sm);padding:.7rem">
                        <?php foreach ($products as $product): ?>
                            <div class="check mb-1">
                                <input id="p<?= e((string) (int) $product['id']) ?>" name="product_ids[]" type="checkbox"
                                       value="<?= e((string) (int) $product['id']) ?>"
                                    <?= in_array((int) $product['id'], $selected, true) ? 'checked' : '' ?>>
                                <label for="p<?= e((string) (int) $product['id']) ?>"><?= e((string) $product['name']) ?></label>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($products === []): ?><p class="small muted mb-0">No products yet.</p><?php endif; ?>
                    </div>

                    <label class="mt-2">Billing cycles</label>
                    <div class="flex flex-wrap">
                        <?php foreach ($cycles as $key => $label): ?>
                            <div class="check">
                                <input id="c<?= e($key) ?>" name="cycles[]" type="checkbox" value="<?= e($key) ?>"
                                    <?= in_array($key, $selectedCycles, true) ? 'checked' : '' ?>>
                                <label for="c<?= e($key) ?>"><?= e($label) ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="hint">Tick none to allow every cycle.</div>
                </div>
            </div>
        </div>

        <div>
            <div class="card">
                <div class="card__head"><h3>Behaviour</h3></div>
                <div class="card__body">
                    <div class="switch-row">
                        <input id="first_order_only" name="first_order_only" type="checkbox" value="1"
                            <?= (int) ($coupon['first_order_only'] ?? 0) === 1 ? 'checked' : '' ?>>
                        <div class="switch-row__text">
                            <strong>First order only</strong>
                            <span class="small muted">Rejected for customers who already ordered.</span>
                        </div>
                    </div>
                    <div class="switch-row">
                        <input id="recurring" name="recurring" type="checkbox" value="1"
                            <?= (int) ($coupon['recurring'] ?? 0) === 1 ? 'checked' : '' ?>>
                        <div class="switch-row__text">
                            <strong>Applies to renewals</strong>
                            <span class="small muted">Recorded for reporting; renewal pricing uses the product price.</span>
                        </div>
                    </div>
                </div>
                <div class="card__foot">
                    <button class="btn btn--block" type="submit"><?= $isNew ? 'Create coupon' : 'Save coupon' ?></button>
                </div>
            </div>

            <?php if (!$isNew): ?>
                <div class="card">
                    <div class="card__head"><h3>Redemptions (<?= e((string) (int) $coupon['used_count']) ?>)</h3></div>
                    <div class="card__body">
                        <?php if ($usages === []): ?>
                            <p class="small muted mb-0">Not redeemed yet.</p>
                        <?php else: ?>
                            <table class="kv">
                                <tbody>
                                <?php foreach ($usages as $usage): ?>
                                    <tr>
                                        <th>
                                            <?= e((string) $usage['customer']) ?>
                                            <div class="tiny muted"><?= e(format_date((string) $usage['created_at'])) ?>
                                                <?= ($usage['order_number'] ?? '') !== '' ? ' &middot; ' . e((string) $usage['order_number']) : '' ?>
                                            </div>
                                        </th>
                                        <td class="right"><?= e(money((float) $usage['discount_amount'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                    <div class="card__foot">
                        <button class="btn btn--danger btn--sm btn--block" type="submit" form="del-coupon">Delete coupon</button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if (!$isNew): ?>
    <form method="post" id="del-coupon" action="<?= e(url('/admin/coupons/' . (int) $coupon['id'] . '/delete')) ?>"
          data-confirm="Delete this coupon? Redeemed coupons are deactivated instead so history is preserved.">
        <?= csrf_field() ?>
    </form>
<?php endif; ?>

<style>@media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }</style>
