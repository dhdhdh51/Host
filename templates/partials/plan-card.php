<?php
/**
 * Pricing card used on the home page and the plans page.
 *
 * @var array<string,mixed> $plan  product row with a `pricing` list
 */
$pricing = $plan['pricing'] ?? [];

// Show the lowest enabled monthly-equivalent price so plans compare fairly.
$best      = null;
$bestPerMo = null;
foreach ($pricing as $row) {
    $months = max(1, cycle_months((string) $row['cycle']));
    $perMo  = (float) $row['price'] / $months;
    if ($bestPerMo === null || $perMo < $bestPerMo) {
        $bestPerMo = $perMo;
        $best      = $row;
    }
}

$specs = [
    'Disk space'     => (string) ($plan['disk_limit'] ?? ''),
    'Bandwidth'      => (string) ($plan['bandwidth_limit'] ?? ''),
    'Websites'       => (string) ($plan['domains_limit'] ?? ''),
    'Databases'      => (string) ($plan['databases_limit'] ?? ''),
    'Email accounts' => (string) ($plan['email_accounts'] ?? ''),
    'FTP accounts'   => (string) ($plan['ftp_accounts'] ?? ''),
];
?>
<div class="plan <?= (int) ($plan['is_featured'] ?? 0) === 1 ? 'plan--featured' : '' ?>">
    <?php if ((int) ($plan['is_featured'] ?? 0) === 1): ?>
        <span class="plan__flag">Most popular</span>
    <?php endif; ?>

    <div class="plan__name"><?= e((string) $plan['name']) ?></div>
    <div class="plan__desc"><?= e((string) ($plan['short_description'] ?? '')) ?></div>

    <?php if ($best !== null): ?>
        <div class="plan__price"><?= e(money((float) $best['price'])) ?></div>
        <div class="plan__cycle">
            per <?= e(strtolower(cycle_label((string) $best['cycle']))) ?>
            <?php if (cycle_months((string) $best['cycle']) > 1): ?>
                &middot; <?= e(money((float) $bestPerMo)) ?>/mo equivalent
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="plan__price">&mdash;</div>
        <div class="plan__cycle">Contact us for pricing</div>
    <?php endif; ?>

    <ul class="plan__specs">
        <?php foreach ($specs as $label => $value): ?>
            <?php if ($value === '') { continue; } ?>
            <li><span class="tick">&#10003;</span> <span><strong><?= e($value) ?></strong> <?= e(strtolower($label)) ?></span></li>
        <?php endforeach; ?>
        <li>
            <span class="<?= (int) ($plan['ssl_included'] ?? 1) === 1 ? 'tick' : 'cross' ?>">
                <?= (int) ($plan['ssl_included'] ?? 1) === 1 ? '&#10003;' : '&times;' ?>
            </span>
            <span>Free SSL certificate</span>
        </li>
        <li>
            <span class="<?= (int) ($plan['auto_provision'] ?? 1) === 1 ? 'tick' : 'cross' ?>">
                <?= (int) ($plan['auto_provision'] ?? 1) === 1 ? '&#10003;' : '&times;' ?>
            </span>
            <span><?= (int) ($plan['auto_provision'] ?? 1) === 1 ? 'Instant automatic setup' : 'Manual setup by our team' ?></span>
        </li>
        <?php if ((int) ($plan['trial_days'] ?? 0) > 0): ?>
            <li><span class="tick">&#10003;</span> <span><?= e((string) (int) $plan['trial_days']) ?> day trial</span></li>
        <?php endif; ?>
        <?php if ((float) ($plan['setup_fee'] ?? 0) > 0): ?>
            <li><span class="cross">i</span> <span><?= e(money((float) $plan['setup_fee'])) ?> one-time setup fee</span></li>
        <?php endif; ?>
    </ul>

    <a class="btn btn--block" href="<?= e(url('/hosting/' . (string) $plan['slug'])) ?>">
        <?= $pricing === [] ? 'View plan' : 'Choose this plan' ?>
    </a>
</div>
