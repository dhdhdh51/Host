<?php
/**
 * Plan detail + order form. The form posts only product id, cycle and domain;
 * pricing is resolved server-side.
 *
 * @var array<string,mixed> $product
 */
$pricing = $product['pricing'] ?? [];
$specs   = [
    'Disk space'      => (string) ($product['disk_limit'] ?? ''),
    'Bandwidth'       => (string) ($product['bandwidth_limit'] ?? ''),
    'Websites'        => (string) ($product['domains_limit'] ?? ''),
    'Subdomains'      => (string) ($product['subdomains_limit'] ?? ''),
    'Databases'       => (string) ($product['databases_limit'] ?? ''),
    'Email accounts'  => (string) ($product['email_accounts'] ?? ''),
    'FTP accounts'    => (string) ($product['ftp_accounts'] ?? ''),
    'PHP version'     => (string) ($product['php_selection'] ?? ''),
];
?>
<section class="section">
    <div class="section__inner">
        <p class="small"><a href="<?= e(url('/hosting')) ?>">&larr; All hosting plans</a></p>

        <div style="display:grid;gap:1.5rem;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);align-items:start"
             class="plan-detail">
            <div>
                <h1><?= e((string) $product['name']) ?></h1>
                <?php if (($product['category_name'] ?? '') !== ''): ?>
                    <span class="badge badge--muted"><?= e((string) $product['category_name']) ?></span>
                <?php endif; ?>

                <?php if (($product['short_description'] ?? '') !== ''): ?>
                    <p class="mt-2" style="font-size:1.02rem;color:var(--muted)">
                        <?= e((string) $product['short_description']) ?>
                    </p>
                <?php endif; ?>

                <?php if (($product['description'] ?? '') !== ''): ?>
                    <div class="card">
                        <div class="card__body">
                            <?= nl2br(e((string) $product['description'])) ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <div class="card__head"><h3>What you get</h3></div>
                    <div class="card__body card__body--flush">
                        <table class="data">
                            <tbody>
                            <?php foreach ($specs as $label => $value): ?>
                                <?php if ($value === '') { continue; } ?>
                                <tr>
                                    <td style="color:var(--muted)"><?= e($label) ?></td>
                                    <td class="right strong"><?= e($value) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr>
                                <td style="color:var(--muted)">Free SSL</td>
                                <td class="right strong"><?= (int) $product['ssl_included'] === 1 ? 'Included' : 'Not included' ?></td>
                            </tr>
                            <tr>
                                <td style="color:var(--muted)">Setup</td>
                                <td class="right strong">
                                    <?= (int) $product['auto_provision'] === 1 ? 'Automatic' : 'Manual by our team' ?>
                                </td>
                            </tr>
                            <?php if ((int) $product['trial_days'] > 0): ?>
                                <tr>
                                    <td style="color:var(--muted)">Trial</td>
                                    <td class="right strong"><?= e((string) (int) $product['trial_days']) ?> days</td>
                                </tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card__head"><h3>Order this plan</h3></div>
                <div class="card__body">
                    <?php if ($pricing === []): ?>
                        <div class="alert alert--warning">
                            This plan has no active pricing right now. Please contact us and we will help you order it.
                        </div>
                        <a class="btn btn--block btn--ghost" href="<?= e(url('/contact')) ?>">Contact us</a>
                    <?php else: ?>
                        <form method="post" action="<?= e(url('/cart/add')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="product_id" value="<?= e((string) (int) $product['id']) ?>">

                            <div class="field">
                                <label for="cycle">Billing cycle</label>
                                <select id="cycle" name="cycle" required>
                                    <?php foreach ($pricing as $row): ?>
                                        <?php $months = max(1, cycle_months((string) $row['cycle'])); ?>
                                        <option value="<?= e((string) $row['cycle']) ?>">
                                            <?= e(cycle_label((string) $row['cycle'])) ?>
                                            &mdash; <?= e(money((float) $row['price'])) ?>
                                            <?php if ($months > 1): ?>
                                                (<?= e(money((float) $row['price'] / $months)) ?>/mo)
                                            <?php endif; ?>
                                            <?php if ((float) $row['setup_fee'] > 0): ?>
                                                + <?= e(money((float) $row['setup_fee'])) ?> setup
                                            <?php endif; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <?php if ((int) $product['requires_domain'] === 1): ?>
                                <div class="field">
                                    <label for="domain">Your domain name <span class="req">*</span></label>
                                    <input id="domain" name="domain" type="text" placeholder="example.com"
                                           value="<?= e((string) old('domain')) ?>" data-domain-field required
                                           autocomplete="off" spellcheck="false">
                                    <div class="hint">
                                        Enter the domain you want hosted, without http:// or www. You can point it at us after setup.
                                    </div>
                                </div>
                            <?php endif; ?>

                            <button class="btn btn--block" type="submit">Add to cart</button>
                            <p class="hint center mt-1">Taxes are calculated at checkout from your billing address.</p>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<style>
    @media (max-width: 900px) {
        .plan-detail { grid-template-columns: 1fr !important; }
    }
</style>
