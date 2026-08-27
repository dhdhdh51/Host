<?php
/**
 * @var list<array{product_id:int,cycle:string,domain:string,added_at:int}> $items
 * @var array<string,mixed>                                                 $quote
 * @var array<string,string>                                                $cycles
 * @var bool                                                                $loggedIn
 */
?>
<section class="section">
    <div class="section__inner" style="max-width:1000px">
        <h1>Your cart</h1>

        <?php foreach (($quote['errors'] ?? []) as $problem): ?>
            <div class="alert alert--warning"><?= e((string) $problem) ?></div>
        <?php endforeach; ?>

        <?php if ($items === [] || ($quote['items'] ?? []) === []): ?>
            <div class="card">
                <div class="empty">
                    <div class="empty__icon">&#128722;</div>
                    <h3>Your cart is empty</h3>
                    <p>Pick a hosting plan and it will show up here with a full price breakdown before you pay.</p>
                    <a class="btn" href="<?= e(url('/hosting')) ?>">Browse hosting plans</a>
                </div>
            </div>
        <?php else: ?>
            <div style="display:grid;gap:1.5rem;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);align-items:start"
                 class="cart-grid">
                <div class="card">
                    <div class="card__head"><h3><?= e((string) count($quote['items'])) ?> item(s)</h3></div>
                    <div class="card__body card__body--flush">
                        <div class="table-wrap">
                            <table class="data stack">
                                <thead>
                                <tr>
                                    <th>Plan</th>
                                    <th>Domain</th>
                                    <th>Billing cycle</th>
                                    <th class="right">Price</th>
                                    <th class="actions"></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($quote['items'] as $index => $item): ?>
                                    <tr>
                                        <td data-label="Plan">
                                            <strong><?= e((string) $item['name']) ?></strong>
                                            <?php if ((float) $item['setup_fee'] > 0): ?>
                                                <div class="tiny muted">
                                                    + <?= e(money((float) $item['setup_fee'], (string) $quote['currency'])) ?> setup fee
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Domain">
                                            <?= $item['domain'] !== '' ? e((string) $item['domain']) : '<span class="muted">&mdash;</span>' ?>
                                        </td>
                                        <td data-label="Billing cycle">
                                            <form method="post" action="<?= e(url('/cart/cycle')) ?>" class="flex" data-no-spinner>
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="index" value="<?= e((string) $index) ?>">
                                                <select name="cycle" onchange="this.form.submit()" style="min-width:150px">
                                                    <?php foreach ($item['product']['pricing'] ?? [] as $priceRow): ?>
                                                        <option value="<?= e((string) $priceRow['cycle']) ?>"
                                                            <?= (string) $priceRow['cycle'] === (string) $item['cycle'] ? 'selected' : '' ?>>
                                                            <?= e(cycle_label((string) $priceRow['cycle'])) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                    <?php if (($item['product']['pricing'] ?? []) === []): ?>
                                                        <option value="<?= e((string) $item['cycle']) ?>" selected>
                                                            <?= e((string) $item['cycle_label']) ?>
                                                        </option>
                                                    <?php endif; ?>
                                                </select>
                                                <noscript><button class="btn btn--sm btn--ghost" type="submit">Update</button></noscript>
                                            </form>
                                        </td>
                                        <td data-label="Price" class="right">
                                            <strong><?= e(money((float) $item['unit_price'], (string) $quote['currency'])) ?></strong>
                                            <?php if ((float) $item['discount'] > 0): ?>
                                                <div class="tiny" style="color:var(--success)">
                                                    &minus;<?= e(money((float) $item['discount'], (string) $quote['currency'])) ?> discount
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="actions" data-label="">
                                            <form method="post" action="<?= e(url('/cart/remove')) ?>"
                                                  data-confirm="Remove this plan from your cart?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="index" value="<?= e((string) $index) ?>">
                                                <button class="btn btn--sm btn--ghost" type="submit">Remove</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card__foot flex-between">
                        <a class="btn btn--ghost btn--sm" href="<?= e(url('/hosting')) ?>">Add another plan</a>
                        <form method="post" action="<?= e(url('/cart/clear')) ?>" data-confirm="Empty your cart?">
                            <?= csrf_field() ?>
                            <button class="btn btn--sm btn--ghost" type="submit">Empty cart</button>
                        </form>
                    </div>
                </div>

                <div>
                    <div class="card">
                        <div class="card__head"><h3>Order summary</h3></div>
                        <div class="card__body">
                            <div class="summary">
                                <div class="summary__row">
                                    <span>Subtotal</span>
                                    <span><?= e(money((float) $quote['subtotal'], (string) $quote['currency'])) ?></span>
                                </div>
                                <?php if ((float) $quote['setup_fees'] > 0): ?>
                                    <div class="summary__row">
                                        <span>Setup fees</span>
                                        <span><?= e(money((float) $quote['setup_fees'], (string) $quote['currency'])) ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if ((float) $quote['discount'] > 0): ?>
                                    <div class="summary__row summary__row--discount">
                                        <span>
                                            Discount
                                            <?php if ($quote['coupon'] !== null): ?>
                                                (<?= e((string) $quote['coupon']['code']) ?>)
                                            <?php endif; ?>
                                        </span>
                                        <span>&minus;<?= e(money((float) $quote['discount'], (string) $quote['currency'])) ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if ((float) $quote['tax'] > 0): ?>
                                    <div class="summary__row">
                                        <span><?= e((string) $quote['tax_label']) ?></span>
                                        <span><?= e(money((float) $quote['tax'], (string) $quote['currency'])) ?></span>
                                    </div>
                                <?php elseif (!$loggedIn): ?>
                                    <div class="summary__row muted small">
                                        <span>Tax</span>
                                        <span>Calculated at checkout</span>
                                    </div>
                                <?php endif; ?>
                                <div class="summary__row summary__row--total">
                                    <span>Total due today</span>
                                    <span><?= e(money((float) $quote['total'], (string) $quote['currency'])) ?></span>
                                </div>
                            </div>

                            <?php if ($loggedIn): ?>
                                <a class="btn btn--block mt-2" href="<?= e(url('/checkout')) ?>">Continue to checkout</a>
                            <?php else: ?>
                                <a class="btn btn--block mt-2" href="<?= e(url('/login')) ?>">Sign in to check out</a>
                                <a class="btn btn--ghost btn--block mt-1" href="<?= e(url('/register')) ?>">Create an account</a>
                                <p class="hint center">Your cart is kept while you sign in.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card__head"><h3>Coupon</h3></div>
                        <div class="card__body">
                            <?php if ($quote['coupon'] !== null): ?>
                                <div class="alert alert--success" style="margin-bottom:.8rem">
                                    <strong><?= e((string) $quote['coupon']['code']) ?></strong> applied
                                    &mdash; you save <?= e(money((float) $quote['discount'], (string) $quote['currency'])) ?>.
                                </div>
                                <form method="post" action="<?= e(url('/cart/coupon/remove')) ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn btn--ghost btn--block btn--sm" type="submit">Remove coupon</button>
                                </form>
                            <?php else: ?>
                                <form method="post" action="<?= e(url('/cart/coupon')) ?>">
                                    <?= csrf_field() ?>
                                    <div class="field">
                                        <input name="coupon_code" type="text" placeholder="Enter code"
                                               maxlength="60" autocomplete="off" style="text-transform:uppercase">
                                    </div>
                                    <button class="btn btn--ghost btn--block btn--sm" type="submit">Apply coupon</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<style>
    @media (max-width: 900px) {
        .cart-grid { grid-template-columns: 1fr !important; }
    }
</style>
