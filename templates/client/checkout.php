<?php
/**
 * @var list<array<string,mixed>>                       $items
 * @var array<string,mixed>                             $quote
 * @var array<string,mixed>|null                        $customer
 * @var array<string,Modules\Payments\GatewayInterface> $gateways
 * @var string                                          $defaultGateway
 * @var string                                          $termsUrl
 */
$addressComplete = ($customer['address1'] ?? '') !== '' && ($customer['country'] ?? '') !== '';
?>
<?php foreach (($quote['errors'] ?? []) as $problem): ?>
    <div class="alert alert--warning"><?= e((string) $problem) ?></div>
<?php endforeach; ?>

<?php if (!$addressComplete): ?>
    <div class="alert alert--warning">
        <strong>Your billing address is incomplete.</strong>
        Tax is calculated from it and it appears on your invoices.
        <a href="<?= e(url('/client/profile')) ?>">Complete your profile</a> before checking out.
    </div>
<?php endif; ?>

<form method="post" action="<?= e(url('/checkout')) ?>">
    <?= csrf_field() ?>
    <div style="display:grid;gap:1.25rem;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);align-items:start" class="cart-grid">
        <div>
            <div class="card">
                <div class="card__head"><h2>Review your order</h2></div>
                <div class="card__body card__body--flush">
                    <div class="table-wrap">
                        <table class="data stack">
                            <thead>
                            <tr><th>Plan</th><th>Domain</th><th>Cycle</th><th class="right">Amount</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($quote['items'] as $item): ?>
                                <tr>
                                    <td data-label="Plan">
                                        <strong><?= e((string) $item['name']) ?></strong>
                                        <?php if ((float) $item['setup_fee'] > 0): ?>
                                            <div class="tiny muted">+ <?= e(money((float) $item['setup_fee'], (string) $quote['currency'])) ?> setup</div>
                                        <?php endif; ?>
                                        <?php if ((int) $item['trial_days'] > 0): ?>
                                            <div class="tiny" style="color:var(--success)"><?= e((string) (int) $item['trial_days']) ?> day trial</div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Domain"><?= e($item['domain'] !== '' ? (string) $item['domain'] : '—') ?></td>
                                    <td data-label="Cycle"><?= e((string) $item['cycle_label']) ?></td>
                                    <td data-label="Amount" class="right">
                                        <?= e(money((float) $item['unit_price'], (string) $quote['currency'])) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card__foot">
                    <a class="small" href="<?= e(url('/cart')) ?>">&larr; Edit cart</a>
                </div>
            </div>

            <div class="card">
                <div class="card__head"><h3>Billing details</h3></div>
                <div class="card__body">
                    <table class="kv">
                        <tbody>
                        <tr><th>Name</th><td><?= e(trim(((string) ($customer['first_name'] ?? '')) . ' ' . ((string) ($customer['last_name'] ?? '')))) ?></td></tr>
                        <tr><th>Email</th><td><?= e((string) ($customer['email'] ?? '')) ?></td></tr>
                        <?php if (($customer['company'] ?? '') !== ''): ?>
                            <tr><th>Company</th><td><?= e((string) $customer['company']) ?></td></tr>
                        <?php endif; ?>
                        <tr>
                            <th>Address</th>
                            <td>
                                <?php
                                $lines = array_filter([
                                    (string) ($customer['address1'] ?? ''),
                                    (string) ($customer['address2'] ?? ''),
                                    trim(implode(', ', array_filter([
                                        (string) ($customer['city'] ?? ''),
                                        (string) ($customer['state'] ?? ''),
                                        (string) ($customer['postcode'] ?? ''),
                                    ]))),
                                    (string) ($customer['country'] ?? ''),
                                ]);
                                ?>
                                <?= $lines === [] ? '<span class="muted">Not provided</span>' : nl2br(e(implode("\n", $lines))) ?>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                    <a class="btn btn--ghost btn--sm mt-1" href="<?= e(url('/client/profile')) ?>">Edit billing details</a>
                </div>
            </div>

            <div class="card">
                <div class="card__head"><h3>Anything we should know?</h3></div>
                <div class="card__body">
                    <div class="field">
                        <label for="notes">Order notes (optional)</label>
                        <textarea id="notes" name="notes" rows="3" maxlength="1000"
                                  placeholder="Migration requests, preferred PHP version, and so on."></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div>
            <div class="card">
                <div class="card__head"><h3>Payment</h3></div>
                <div class="card__body">
                    <div class="summary mb-2">
                        <div class="summary__row"><span>Subtotal</span><span><?= e(money((float) $quote['subtotal'], (string) $quote['currency'])) ?></span></div>
                        <?php if ((float) $quote['setup_fees'] > 0): ?>
                            <div class="summary__row"><span>Setup fees</span><span><?= e(money((float) $quote['setup_fees'], (string) $quote['currency'])) ?></span></div>
                        <?php endif; ?>
                        <?php if ((float) $quote['discount'] > 0): ?>
                            <div class="summary__row summary__row--discount">
                                <span>Discount<?= $quote['coupon'] !== null ? ' (' . e((string) $quote['coupon']['code']) . ')' : '' ?></span>
                                <span>&minus;<?= e(money((float) $quote['discount'], (string) $quote['currency'])) ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if ((float) $quote['tax'] > 0): ?>
                            <div class="summary__row"><span><?= e((string) $quote['tax_label']) ?></span><span><?= e(money((float) $quote['tax'], (string) $quote['currency'])) ?></span></div>
                        <?php endif; ?>
                        <div class="summary__row summary__row--total">
                            <span>Total due today</span><span><?= e(money((float) $quote['total'], (string) $quote['currency'])) ?></span>
                        </div>
                    </div>

                    <?php if ((float) $quote['total'] <= 0): ?>
                        <div class="alert alert--success">
                            No payment is needed for this order. Your hosting is set up as soon as you place it.
                        </div>
                    <?php elseif ($gateways === []): ?>
                        <div class="alert alert--warning">
                            No payment method is enabled. Place the order and our team will send you payment instructions.
                        </div>
                    <?php else: ?>
                        <label>Payment method</label>
                        <?php foreach ($gateways as $key => $gateway): ?>
                            <div class="check mb-1">
                                <input id="pay-<?= e($key) ?>" type="radio" name="gateway" value="<?= e($key) ?>"
                                    <?= $defaultGateway === $key ? 'checked' : '' ?> required>
                                <label for="pay-<?= e($key) ?>"><?= e($gateway->label()) ?></label>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <div class="check mt-2 mb-2">
                        <input id="accept_terms" name="accept_terms" type="checkbox" value="1" required>
                        <label for="accept_terms">
                            I have read and accept the
                            <a href="<?= e($termsUrl) ?>" target="_blank" rel="noopener">Terms of Service</a>
                            and <a href="<?= e(url('/refund-policy')) ?>" target="_blank" rel="noopener">Refund Policy</a>.
                        </label>
                    </div>

                    <button class="btn btn--block" type="submit" <?= $addressComplete ? '' : 'disabled' ?>>
                        Place order
                    </button>
                    <p class="hint center">
                        Hosting is created automatically once your payment is confirmed by the provider.
                    </p>
                </div>
            </div>
        </div>
    </div>
</form>

<style>
    @media (max-width: 980px) { .cart-grid { grid-template-columns: 1fr !important; } }
</style>
